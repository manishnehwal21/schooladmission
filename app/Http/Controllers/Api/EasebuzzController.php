<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NewAdmissionClass;
use App\Models\OnlineAdmissionFee;
use App\Models\OnlineAdmissionForm;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class EasebuzzController extends Controller
{
    private const CALLBACK_PATH = '/api/admission/payment/easebuzz/callback';

    public function initiate(Request $request): JsonResponse
    {
        $school = $request->attributes->get('school_code');
        $gateway = config("payment.{$school}.Easebuzz");

        if (! $gateway) {
            return $this->error('Easebuzz is unavailable for this school.', 422);
        }

        $validator = Validator::make($request->all(), [
            'OrderId' => ['required', 'string', 'alpha_dash:ascii', 'max:40'],
            'form_id' => ['required', 'string', 'max:50', 'not_regex:/\|/'],
            'nar_id' => ['sometimes', 'required', 'integer'],
            'account_name' => ['required', 'string', Rule::in(array_keys(array_filter($gateway, 'is_array')))],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
            'firstname' => ['required', 'string', 'max:100', 'not_regex:/\|/'],
            'lastname' => ['nullable', 'string', 'max:100', 'not_regex:/\|/'],
            'parent_name' => ['required', 'string', 'max:100', 'not_regex:/\|/'],
            'email' => ['required', 'email', 'max:254', 'not_regex:/\|/'],
            'phone' => ['required', 'digits:10'],
            'productinfo' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid payment details.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $input = $validator->validated();
        $form = OnlineAdmissionForm::where('form_id', $input['form_id'])->first();
        if (! $form) {
            return $this->error('Admission form not found.', 404);
        }

        if (isset($input['nar_id']) && (int) $form->nar_id !== (int) $input['nar_id']) {
            return $this->error('Admission form does not belong to this registration.', 403);
        }

        $admissionClass = NewAdmissionClass::query()
            ->where('class_id', $form->class_id)
            ->where('academic_yr', $form->academic_yr)
            ->where('publish', 'Y')
            ->when($form->type, fn ($query, $type) => $query->where('type', $type))
            ->first();
        $className = DB::table('class')
            ->where('class_id', $form->class_id)
            ->where('academic_yr', $form->academic_yr)
            ->value('name');

        if (! $admissionClass || ! $className) {
            return $this->error('Admission class information not found.', 404);
        }

        $accountName = DB::table('bank_account_name')
            ->where('id', $admissionClass->account_id)
            ->value('account_name');

        if ($accountName !== $input['account_name']) {
            return $this->error('The payment account does not match the admission class.', 422);
        }

        $amount = number_format((float) $admissionClass->application_form_fee, 2, '.', '');
        if ((float) $amount <= 0 || $amount !== number_format((float) $input['amount'], 2, '.', '')) {
            return $this->error('The amount does not match the admission form fee.', 422);
        }

        $merchant = $gateway[$accountName];
        $baseUrl = rtrim((string) $gateway['base_url'], '/');
        $callbackBaseUrl = rtrim((string) ($gateway['callback_base_url'] ?? rtrim((string) config('app.url'), '/').self::CALLBACK_PATH), '/');
        $invalidSettings = array_keys(array_filter([
            "{$school}_EB_{$accountName}_KEY" => blank($merchant['key'] ?? null),
            "{$school}_EB_{$accountName}_salt" => blank($merchant['salt'] ?? null),
            'EASEBUZZ_BASE_URL' => ! str_starts_with($baseUrl, 'https://') || ! filter_var($baseUrl, FILTER_VALIDATE_URL),
            'EASEBUZZ_CALLBACK_BASE_URL' => ! str_starts_with($callbackBaseUrl, 'https://')
                || ! filter_var($callbackBaseUrl, FILTER_VALIDATE_URL)
                || ! str_ends_with((string) parse_url($callbackBaseUrl, PHP_URL_PATH), self::CALLBACK_PATH)
                || strpbrk($callbackBaseUrl, '?#') !== false,
        ]));
        if ($invalidSettings !== []) {
            Log::warning('Easebuzz payment configuration is incomplete.', [
                'school' => $school,
                'account' => $accountName,
                'invalid_settings' => $invalidSettings,
            ]);

            return $this->error('Easebuzz payment configuration is incomplete.', 503);
        }

        $callbackPath = URL::signedRoute('admission.payment.easebuzz.callback', [
            'school' => $school,
            'account' => $accountName,
            'order' => $input['OrderId'],
        ], absolute: false);
        $callbackUrl = $callbackBaseUrl.Str::after($callbackPath, self::CALLBACK_PATH);

        $payload = [
            'key' => $merchant['key'],
            'txnid' => $input['OrderId'],
            'amount' => $amount,
            'productinfo' => 'Admission Form Fee',
            'firstname' => $input['parent_name'],
            'email' => $input['email'],
            'udf1' => (string) $input['phone'],
            'udf2' => $input['firstname'].($input['lastname'] ?? ''),
            'udf3' => $form->form_id,
            'udf4' => $className,
            'udf5' => '',
        ];

        // UDF6 through UDF10 are empty but still occupy positions in the hash.
        $payload['hash'] = hash('sha512', implode('|', [
            ...array_values($payload), '', '', '', '', '', $merchant['salt'],
        ]));
        $payload['phone'] = $payload['udf1'];
        $payload['surl'] = $callbackUrl;
        $payload['furl'] = $callbackUrl;

        $payment = DB::transaction(function () use ($form, $input, $amount, $payload) {
            // Serialize attempts for this admission form while checking its payment records.
            OnlineAdmissionForm::whereKey($form->getKey())->lockForUpdate()->firstOrFail();

            if (OnlineAdmissionFee::where('OrderId', $input['OrderId'])->lockForUpdate()->first(['adfees_payment_id'])
                || OnlineAdmissionFee::where('form_id', $form->form_id)->where('status', 'S')->exists()) {
                return null;
            }

            return OnlineAdmissionFee::create([
                'OrderId' => $input['OrderId'],
                'status' => 'A',
                'form_id' => $form->form_id,
                'first_name' => $input['firstname'],
                'last_name' => $input['lastname'] ?? '',
                'parent_name' => $input['parent_name'],
                'phone' => $payload['phone'],
                'email' => $input['email'],
                'remark' => $input['productinfo'] ?? $payload['productinfo'],
                'payment_date' => now()->toDateString(),
                'amount' => $amount,
                'academic_yr' => $form->academic_yr,
                'Trnx_ref_no' => 0,
                'Status_code' => 'A',
                'Status_desc' => 'Payment Attempted',
                'synced_later' => 'N',
            ]);
        }, 3);

        if (! $payment) {
            return $this->error('This order ID is already in use or the admission fee has already been paid.', 409);
        }

        try {
            $response = Http::asForm()->acceptJson()->withoutRedirecting()
                ->connectTimeout(10)->timeout(30)
                ->post($baseUrl.'/payment/initiateLink', $payload);
        } catch (ConnectionException) {
            return $this->error('Unable to connect to Easebuzz.', 502);
        }

        $token = $response->json('data');
        if (! $response->successful() || ! in_array($response->json('status'), [1, '1', true], true)
            || ! is_string($token) || trim($token) === '' || in_array($token, ['.', '..'], true)) {
            return $this->error('Easebuzz could not initiate the payment.', 502);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => $payment->OrderId,
                'form_id' => $payment->form_id,
                'amount' => $amount,
                'status' => $payment->status,
                'redirect_url' => $baseUrl.'/pay/'.rawurlencode($token),
            ],
        ], 201);
    }

    public function callback(Request $request, string $school, string $account, string $order): JsonResponse|RedirectResponse
    {
        $gateway = config("payment.{$school}.Easebuzz", []);
        $merchant = $gateway[$account] ?? null;
        if (blank($merchant['key'] ?? null) || blank($merchant['salt'] ?? null)
            || ! config("database.connections.{$school}")) {
            return $this->error('Easebuzz merchant account is unavailable.', 404);
        }

        // Hash the original POST values in the order used by the Easebuzz response.
        $fields = ['status', 'udf10', 'udf9', 'udf8', 'udf7', 'udf6', 'udf5', 'udf4', 'udf3', 'udf2', 'udf1',
            'email', 'firstname', 'productinfo', 'amount', 'txnid', 'key'];
        $details = [];
        foreach ($fields as $field) {
            $value = $request->post($field) ?? '';
            if (! is_string($value) || str_contains($value, '|')) {
                return $this->error('Invalid Easebuzz callback fields.', 400);
            }
            $details[$field] = $value;
        }

        $receivedHash = $request->post('hash');
        $expectedHash = hash('sha512', implode('|', [$merchant['salt'], ...array_values($details)]));
        if (! is_string($receivedHash) || ! hash_equals($expectedHash, strtolower($receivedHash))
            || $details['key'] !== $merchant['key'] || $details['txnid'] !== $order) {
            return $this->error('Invalid Easebuzz callback signature or order.', 400);
        }

        $status = match (strtolower($details['status'])) {
            'success' => 'S',
            'failure', 'failed', 'usercancelled' => 'F',
            default => 'A',
        };
        $reference = $request->post('bank_ref_num') ?: $request->post('easepayid');
        $reference = is_string($reference) && preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/', $reference) ? $reference : null;
        $description = $request->post('error_Message');
        $description = is_string($description) ? Str::limit(trim($description), 255, '') : '';

        $result = DB::connection($school)->transaction(function () use ($school, $order, $details, $status, $reference, $description) {
            $form = OnlineAdmissionForm::on($school)->where('form_id', $details['udf3'])->lockForUpdate()->first();
            $payment = OnlineAdmissionFee::on($school)->where('OrderId', $order)->lockForUpdate()->first();
            if (! $payment) {
                return $this->error('Easebuzz payment not found.', 404);
            }
            if ($details['udf3'] !== $payment->form_id || $details['productinfo'] !== 'Admission Form Fee'
                || ! preg_match('/\A\d+(?:\.\d{1,2})?\z/', $details['amount'])
                || number_format((float) $details['amount'], 2, '.', '') !== number_format((float) $payment->amount, 2, '.', '')) {
                return $this->error('Easebuzz callback does not match the saved payment.', 400);
            }

            if (! $form) {
                return $this->error('Online admission form not found.', 404);
            }

            $newSuccess = $status === 'S' && $payment->status !== 'S';
            if ($payment->status !== 'S' && $status !== 'A') {
                $payment->update([
                    'status' => $status,
                    'Status_code' => $status,
                    'Status_desc' => $description !== '' ? $description : ($status === 'S' ? 'Payment Successful' : 'Payment Failed'),
                    'Trnx_ref_no' => $status === 'S' ? ($reference ?? $payment->Trnx_ref_no) : $payment->Trnx_ref_no,
                ]);

                // A failure on another order must not undo a successful form payment.
                if ($status === 'S' || ! OnlineAdmissionFee::on($school)->where('form_id', $form->form_id)->where('status', 'S')->exists()) {
                    $form->update(['status' => $status]);
                }
            }

            return [$payment, $form, $newSuccess];
        }, 3);

        if ($result instanceof JsonResponse) {
            return $result;
        }

        [$payment, $form, $newSuccess] = $result;
        if ($newSuccess) {
            $this->sendFinanceReceipt($gateway['finance_receipt_url'] ?? null, $school, $payment, $form);
        } elseif ($status === 'S') {
            Log::notice('Easebuzz finance receipt skipped for an already successful payment.', [
                'school' => $school, 'order_id' => $payment->OrderId,
            ]);
        }

        $data = [
            'success' => $payment->status === 'S' ? '1' : '0',
            'form_id' => $payment->form_id,
            'order_id' => $payment->OrderId,
            'status' => $payment->status,
            'status_desc' => $payment->Status_desc,
            'Trnx_ref_no' => $payment->Trnx_ref_no,
            'payment_date' => now('Asia/Kolkata')->toDateString(),
            'amount' => $payment->amount,
            'first_name' => $payment->first_name,
            'last_name' => $payment->last_name,
            'short_name' => $school,
            'message' => match ($payment->status) {
                'S' => 'Payment successful.',
                'F' => 'Payment failed.',
                default => 'Payment status is pending.',
            },
        ];

        if ($request->expectsJson()) {
            return response()->json(['success' => $payment->status === 'S', 'data' => $data]);
        }

        $frontend = rtrim((string) config('services.admission.frontend_url'), '/');
        if ($frontend === '') {
            return $this->error('Admission frontend URL is not configured.', 503);
        }

        $query = http_build_query(Arr::only($data, ['success', 'form_id', 'order_id', 'status', 'message']));

        return redirect()->away("{$frontend}/{$school}/dashboard?{$query}", 303);
    }

    private function sendFinanceReceipt(?string $url, string $school, OnlineAdmissionFee $payment, OnlineAdmissionForm $form): void
    {
        $context = ['school' => $school, 'order_id' => $payment->OrderId];
        $url = trim((string) $url);
        if (! str_starts_with($url, 'https://') || ! filter_var($url, FILTER_VALIDATE_URL)) {
            Log::warning('Easebuzz finance receipt could not be delivered.', $context + [
                'reason' => $url === '' ? 'missing_finance_url' : 'invalid_finance_url',
            ]);

            return;
        }

        try {
            $className = DB::connection($school)->table('class')
                ->where('class_id', $form->class_id)
                ->where('academic_yr', $form->academic_yr)
                ->value('name');

            $academicYear = trim((string) $payment->academic_yr);
            if (preg_match('/\A(\d{4})-(\d{2})\z/', $academicYear, $yearParts)) {
                $startYear = (int) $yearParts[1];
                $endYear = intdiv($startYear, 100) * 100 + (int) $yearParts[2];
                if ($endYear < $startYear) {
                    $endYear += 100;
                }
                $academicYear = "{$startYear}-{$endYear}";
            }

            $response = Http::asMultipart()->withoutRedirecting()->connectTimeout(5)->timeout(10)->post($url, [
                'name' => trim($payment->first_name.' '.$payment->last_name),
                'class' => $className ?? '',
                'address' => implode(', ', [$form->locality, $form->city, $form->state]),
                'payment_date' => $payment->payment_date,
                'amount' => (int) round((float) $payment->amount * 100),
                'transaction_id' => $payment->Trnx_ref_no,
                'academic_yr' => $academicYear,
                'OrderId' => $payment->OrderId,
            ]);
        } catch (\Exception $exception) {
            Log::warning('Easebuzz finance receipt could not be delivered.', $context + [
                'reason' => $exception instanceof ConnectionException ? 'connection_failed' : 'receipt_preparation_failed',
                'exception' => $exception::class,
            ]);

            return;
        }

        $context['http_status'] = $response->status();
        if (! $response->successful()) {
            Log::warning('Easebuzz finance receipt could not be delivered.', $context + ['reason' => 'finance_http_error']);

            return;
        }

        $reply = $response->json();
        // The legacy endpoint can print diagnostic text before its final JSON object.
        if (! is_array($reply) && preg_match('/(\{\s*"(?:status|success)"\s*:[^{}]*\})\s*\z/s', $response->body(), $match)) {
            $reply = json_decode($match[1], true);
        }

        $statuses = collect([$reply['success'] ?? null, $reply['status'] ?? null])->map(
            fn ($status) => is_string($status) ? strtolower(trim($status)) : $status
        );
        $failureStatuses = [false, 0, '0', 'false', 'failed', 'failure', 'error'];
        $successStatuses = [true, 1, '1', 'true', 'success', 'successful'];
        $rejected = $statuses->contains(fn ($status) => in_array($status, $failureStatuses, true));
        $accepted = $statuses->contains(fn ($status) => in_array($status, $successStatuses, true));

        if ($rejected || ! $accepted) {
            Log::warning('Easebuzz finance receipt could not be delivered.', $context + [
                'reason' => $rejected ? 'finance_rejected_receipt' : 'finance_unconfirmed_response',
            ]);

            return;
        }

        Log::info('Easebuzz finance receipt POST returned a successful response.', $context);
    }

    private function error(string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message], $status);
    }
}
