<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OnlineAdmissionFee;
use App\Models\OnlineAdmissionForm;
use App\Models\NewAdmissionClass;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\WorldlineService;
use Illuminate\Support\Facades\DB;

class AdmissionPaymentController extends Controller
{
    public function createPayment(
        Request $request,
        WorldlineService $worldlineService
    ) {
        // 1. Validate form_id
        $validated = $request->validate([
            'form_id' => 'required|string|max:50|exists:online_admission_form,form_id',
            'nar_id' => 'sometimes|integer',
        ]);

        // 2. Find admission form
        $admissionForm = OnlineAdmissionForm::where(
            'form_id',
            $validated['form_id']
        )->first();

        if (!$admissionForm) {
            return response()->json([
                'success' => false,
                'message' => 'Admission form not found.',
            ], 404);
        }

        if (isset($validated['nar_id'])
            && (int) $admissionForm->nar_id !== (int) $validated['nar_id']) {
            return response()->json([
                'success' => false,
                'message' => 'You are not authorized to pay for this admission form.',
            ], 403);
        }

        // 3. Check if payment is already completed
        $successfulPayment = OnlineAdmissionFee::where(
            'form_id',
            $admissionForm->form_id
        )
        ->where('status', 'S')
        ->first();

        if ($successfulPayment) {
            return response()->json([
                'success' => false,
                'message' => 'Payment has already been completed for this admission form.',
                'data' => [
                    'form_id' => $admissionForm->form_id,
                    'order_id' => $successfulPayment->OrderId,
                    'amount' => $successfulPayment->amount,
                    'status' => $successfulPayment->status,
                ],
            ], 409);
        }

        // 4. Find class + academic year
        $admissionClass = NewAdmissionClass::where(
            'class_id',
            $admissionForm->class_id
        )
        ->where(
            'academic_yr',
            $admissionForm->academic_yr
        )
        ->where('publish', 'Y')
        ->first();

        if (!$admissionClass) {
            return response()->json([
                'success' => false,
                'message' => 'Admission class information not found.',
            ], 404);
        }

        // 5. Fetch application form fee
        $amount = $admissionClass->application_form_fee;

        // 6. Generate unique OrderId
        do {
            $orderId = 'ADM' . now()->format('ymdHis') . strtoupper(
                Str::random(4)
            );
        } while (
            OnlineAdmissionFee::where('OrderId', $orderId)->exists()
        );

        // 7. Insert payment attempt
        $payment = OnlineAdmissionFee::create([
            'OrderId'      => $orderId,
            'status'       => 'A',
            'form_id'      => $admissionForm->form_id,

            'first_name'   => $admissionForm->first_name,
            'last_name'    => $admissionForm->last_name ?? '',

            'parent_name'  => $admissionForm->father_name
                              ?? $admissionForm->mother_name
                              ?? '',

            'phone'        => $admissionForm->sms_sending_phone_no,

            'email'        => $admissionForm->f_email
                              ?? $admissionForm->m_emailid
                              ?? '',

            'remark'       => 'Admission Form Fee',
            'payment_date' => now()->toDateString(),
            'amount'       => $amount,

            // Worldline transaction reference will be updated
            // after the payment callback.
            'Trnx_ref_no'  => 0,

            'rrn'          => null,

            'Status_code'  => 'A',
            'Status_desc'  => 'Payment Attempted',
            'synced_later' => 'N',

            'academic_yr'  => $admissionForm->academic_yr,
        ]);

        // 8. Send payment request to Worldline
        try {
            $schoolCode = $request->attributes->get('school_code');
            if (!$schoolCode) {
                return response()->json([
                    'success' => false,
                    'message' => 'School context is missing.',
                ], 400);
            }

            $worldlineResponse = $worldlineService->createPayment([
                'amount'   => $payment->amount,
                'order_id' => $payment->OrderId,
                'phone'    => $payment->phone,
                'email'    => $payment->email,
            ], $schoolCode);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to initialize payment gateway.',
                'error'   => $e->getMessage(),
            ], 500);
        }

        // 9. Return payment information
        return response()->json([
            'success' => true,
            'message' => 'Payment created successfully.',
            'data' => [
                'payment_id'   => $payment->adfees_payment_id,
                'form_id'      => $payment->form_id,
                'order_id'     => $payment->OrderId,
                'amount'       => $payment->amount,
                'currency'     => 'INR',
                'status'       => $payment->status,
                'academic_yr'  => $payment->academic_yr,
                'class_id'     => $admissionForm->class_id,

                // Worldline bank/payment page URL
                'bank_acs_url' => $worldlineResponse['bank_acs_url'],
            ],
        ], 201);
    }

    /**
 * Get payment status by Order ID.
 *
 * GET:
 * /api/admission/payment/{orderId}
 */
public function paymentStatus(Request $request, $orderId)
{
    $validated = $request->validate([
        'nar_id' => 'sometimes|integer',
    ]);

    $payment = OnlineAdmissionFee::where(
        'OrderId',
        $orderId
    )->first();

    if (!$payment) {
        return response()->json([
            'success' => false,
            'message' => 'Payment record not found.',
        ], 404);
    }

    $admissionForm = OnlineAdmissionForm::where(
        'form_id',
        $payment->form_id
    )->first();

    if (!$admissionForm) {
        return response()->json([
            'success' => false,
            'message' => 'Admission form not found for this payment.',
        ], 404);
    }

    if (isset($validated['nar_id'])
        && (int) $admissionForm->nar_id !== (int) $validated['nar_id']) {
        return response()->json([
            'success' => false,
            'message' => 'You are not authorized to view this payment.',
        ], 403);
    }

    return response()->json([
        'success' => true,
        'message' => 'Payment status fetched successfully.',
        'data' => [
            'payment_id' => $payment->adfees_payment_id,
            'order_id' => $payment->OrderId,
            'form_id' => $payment->form_id,
            'amount' => $payment->amount,
            'status' => $payment->status,
            'status_description' => $payment->Status_desc,
            'transaction_reference' => $payment->Trnx_ref_no,
            'rrn' => $payment->rrn,
            'payment_date' => $payment->payment_date,
            'academic_yr' => $payment->academic_yr,
        ],
    ]);
}


    /**
     * Handle Worldline payment callback.
     */
  public function paymentCallback(
        Request $request,
        WorldlineService $worldlineService,
        ?string $school = null,
        ?string $account = null,
        ?string $order = null,
    ) {
        $message = $request->input('msg');
        if (! is_string($message) || $message === '' || ! ctype_xdigit($message) || strlen($message) % 2 !== 0) {
            return response()->json(['success' => false, 'message' => 'Invalid Worldline callback message.'], 400);
        }

        try {
            $merchant = $school === null
                ? config('payment.worldline')
                : $worldlineService->merchantSettings($school, $account);
        } catch (\Exception) {
            return response()->json(['success' => false, 'message' => 'Unknown Worldline merchant account.'], 400);
        }

        if (blank($merchant['key']) || blank($merchant['iv'])) {
            return response()->json(['success' => false, 'message' => 'Worldline callback is not configured.'], 503);
        }

        try {
            $callback = json_decode(
                $worldlineService->decryptAesHex($message, $merchant['key'], $merchant['iv']),
                associative: true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (\Exception) {
            return response()->json(['success' => false, 'message' => 'Invalid Worldline callback message.'], 400);
        }

        $orderId = $callback['merchantTransactionIdentifier'] ?? null;
        $merchantId = $callback['merchantIdentifier'] ?? null;
        if (! is_string($orderId) || $orderId === '' || ($order !== null && $orderId !== $order)
            || ($merchantId !== null && filled($merchant['mid']) && (string) $merchantId !== (string) $merchant['mid'])) {
            return response()->json(['success' => false, 'message' => 'Worldline callback does not match the payment.'], 400);
        }

        if ($school === null) {
            // Older callbacks carry only the order ID. Keep resolving those across the school databases.
            $schools = array_filter(array_keys(config('payment.worldline.schools')), fn ($code) =>
                OnlineAdmissionFee::on($code)->where('OrderId', $orderId)->exists()
            );
            if (count($schools) !== 1) {
                return response()->json(['success' => false, 'message' => 'Worldline payment could not be identified.'], 404);
            }
            $school = reset($schools);
        }

        $transaction = $callback['paymentMethod']['paymentTransaction'] ?? [];
        $description = $transaction['statusMessage'] ?? '';
        $reference = $transaction['reference'] ?? null;
        $reportedAmount = $transaction['amount'] ?? null;
        $status = match (strtolower(trim(is_string($description) ? $description : ''))) {
            'success' => 'S',
            'failure' => 'F',
            default => 'A',
        };

        if ($order !== null && $status === 'S' && (! is_scalar($reference) || blank((string) $reference))) {
            return response()->json(['success' => false, 'message' => 'Worldline transaction reference is missing.'], 400);
        }

        return DB::connection($school)->transaction(function () use ($school, $orderId, $status, $description, $reference, $reportedAmount) {
            $payment = OnlineAdmissionFee::on($school)->where('OrderId', $orderId)->lockForUpdate()->first();
            if (! $payment) {
                return response()->json(['success' => false, 'message' => 'Worldline payment not found.'], 404);
            }

            if ($reportedAmount !== null && (! is_numeric($reportedAmount)
                || number_format((float) $reportedAmount, 2, '.', '') !== number_format((float) $payment->amount, 2, '.', ''))) {
                return response()->json(['success' => false, 'message' => 'Worldline callback amount does not match the payment.'], 400);
            }

            if ($payment->status !== 'S' && $status !== 'A') {
                $payment->update([
                    'status' => $status,
                    'Status_code' => $status,
                    'Status_desc' => $description,
                    'Trnx_ref_no' => $status === 'S' ? ($reference ?? 0) : $payment->Trnx_ref_no,
                ]);
            }

            if ($status === 'S') {
                OnlineAdmissionForm::on($school)
                    ->where('form_id', $payment->form_id)
                    ->update(['status' => 'S']);
            }

            return $this->paymentRedirect([
                'success' => $payment->status === 'S',
                'message' => match ($payment->status) {
                    'S' => 'Payment successful.',
                    'F' => 'Payment failed.',
                    default => 'Payment status is pending.',
                },
                'data' => [
                    'order_id' => $payment->OrderId,
                    'form_id' => $payment->form_id,
                    'status' => $payment->status,
                    'school_code' => $school,
                ],
            ]);
        }, 3);
    }

    // private function paymentRedirect(array $payload, int $status = 302)
    // {
    //     $url = config('payment.worldline.frontend_return_url');

    //     if (!$url) {
    //         return response()->json($payload, $status);
    //     }

    //     return redirect()->away($url . (str_contains($url, '?') ? '&' : '?') . http_build_query([
    //         'success' => $payload['success'] ? '1' : '0',
    //         'form_id' => $payload['data']['form_id'] ?? null,
    //         'order_id' => $payload['data']['order_id'] ?? null,
    //         'status' => $payload['data']['status'] ?? null,
    //         'message' => $payload['message'] ?? null,
    //     ]));
    // }
    
//     private function paymentRedirect(
//     array $payload,
//     int $status = 302
// ) {
//     $baseUrl = 'https://admtest.evolvu.in';

//     // School code must come from the trusted payment record
//     $schoolCode = strtoupper(
//         trim($payload['data']['school_code'] ?? '')
//     );

//     $allowedSchools = ['SACS', 'HSCS', 'JPS', 'STCS'];

//     if (!in_array($schoolCode, $allowedSchools, true)) {
//         return response()->json([
//             'success' => false,
//             'message' => 'Invalid or missing school code.'
//         ], 400);
//     }

//     // Generate school-specific frontend URL
//     $url = $baseUrl . '/' . $schoolCode . '/dashboard';

//     return redirect()->away(
//         $url . '?' . http_build_query([
//             'success' => !empty($payload['success']) ? '1' : '0',
//             'form_id' => $payload['data']['form_id'] ?? null,
//             'order_id' => $payload['data']['order_id'] ?? null,
//             'status' => $payload['data']['status'] ?? null,
//             'message' => $payload['message'] ?? null,
//         ])
//     );
// }

private function paymentRedirect(array $payload, int $status = 302)
{
    $schoolCode = strtoupper(trim(
        $payload['data']['school_code'] ?? ''
    ));

    if (!in_array($schoolCode, ['SACS', 'HSCS', 'JPS', 'STCS'], true)) {
        \Log::error('Worldline redirect school code missing', [
            'payload' => $payload,
        ]);

        return response()->json([
            'success' => false,
            'message' => $payload['message'] ?? 'Unable to identify school.',
        ], 500);
    }
    
    $baseUrl = rtrim(
        (string) config('services.admission.frontend_url'),
        '/'
    );

    if ($baseUrl === '') {
        return response()->json([
            'success' => false,
            'message' => 'Admission frontend URL is not configured.',
        ], 500);
    }

    $url = "{$baseUrl}/{$schoolCode}/dashboard";

    return redirect()->away($url . '?' . http_build_query([
        'success' => !empty($payload['success']) ? '1' : '0',
        'form_id' => $payload['data']['form_id'] ?? null,
        'order_id' => $payload['data']['order_id'] ?? null,
        'status' => $payload['data']['status'] ?? null,
        'message' => $payload['message'] ?? null,
    ]));
}

    public function getPaymentGateway(Request $request)
    {
        $paymentGateway = DB::table('bank_account_name as ban')
            ->join('account_pg_mapping as apm', 'apm.account_id', '=', 'ban.id')
            ->join('payment_gateways as pg', 'pg.pg_id', '=', 'apm.pg_id')
            ->where('ban.id', $request->account_id)
            ->select(
                'pg.pg_id',
                'pg.name as payment_gateway_name'
            )
            ->first();

        return response()->json([
            'status' => 200,
            'data' => $paymentGateway,
            'success' => true
        ]);
    }
}