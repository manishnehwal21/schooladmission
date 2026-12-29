<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class WorldlineService
{
    public function merchantSettings(string $schoolCode, string $accountName): array
    {
        $schoolMerchants = config('payment.worldline.schools', []);
        if (! isset($schoolMerchants[$schoolCode])) {
            throw new Exception('Invalid school code.');
        }

        $accounts = config("payment.{$schoolCode}.worldline", []);
        $settings = $accounts ? ($accounts[$accountName] ?? []) : $schoolMerchants[$schoolCode];
        if (blank($settings['mid'] ?? null) || blank($settings['key'] ?? null) || blank($settings['iv'] ?? null)) {
            throw new Exception("Worldline configuration is missing for {$schoolCode} / {$accountName}.");
        }

        return $settings;
    }

    // Older admission controllers pass only the payment data and school code.
    private function accountForOrder(string $schoolCode, string $orderId): string
    {
        if (! isset(config('payment.worldline.schools', [])[$schoolCode]) || blank($orderId)) {
            throw new Exception('Invalid Worldline school or order.');
        }

        $db = DB::connection($schoolCode);
        $form = $db->table('online_admfee as fee')
            ->join('online_admission_form as form', 'form.form_id', '=', 'fee.form_id')
            ->where('fee.OrderId', $orderId)
            ->whereColumn('form.academic_yr', 'fee.academic_yr')
            ->select('form.*')
            ->sole();

        $account = $db->table('new_admission_class as classes')
            ->leftJoin('bank_account_name as bank', 'bank.id', '=', 'classes.account_id')
            ->where('classes.class_id', $form->class_id)
            ->where('classes.academic_yr', $form->academic_yr)
            ->where('classes.publish', 'Y')
            ->when($form->type ?? null, fn ($query, $type) => $query->where('classes.type', $type))
            ->distinct()
            ->select('classes.account_id', 'bank.account_name')
            ->sole();

        if (blank($account->account_name)) {
            throw new Exception('Bank account not found for this admission class.');
        }

        return $account->account_name;
    }

    public function createPayment(array $paymentData, string $schoolCode, ?string $accountName = null): array
    {
        $accountName ??= $this->accountForOrder($schoolCode, $paymentData['order_id'] ?? '');
        ['mid' => $mid, 'key' => $key, 'iv' => $iv] = $this->merchantSettings($schoolCode, $accountName);
        $callbackPath = URL::signedRoute('admission.payment.account-callback', [
            'school' => $schoolCode,
            'account' => $accountName,
            'order' => $paymentData['order_id'],
        ], absolute: false);
        $callbackBase = rtrim((string) config('payment.worldline.callback_base_url'), '/');
        $callbackUrl = $callbackBase === ''
            ? url($callbackPath)
            : $callbackBase.Str::after($callbackPath, route('admission.payment.callback', absolute: false));

        $data = [
            'merchant' => [
                'identifier' => $mid,
                'responseEndpointURL' => $callbackUrl,
            ],

            'cart' => [
                'item' => [
                    [
                        'amount' => $paymentData['amount'],
                        'identifier' => 'FIRST',
                        'description' => $schoolCode,
                    ],
                ],
            ],

            'payment' => [
                'method' => [
                    'token' => '470',
                ],
                'instrument' => [
                    'token' => '',
                ],
            ],

            'transaction' => [
                'deviceIdentifier' => 'web',
                'amount' => $paymentData['amount'],
                'type' => 'SALE',
                'description' => '',
                'currency' => 'INR',
                'isRegistration' => 'N',
                'identifier' => $paymentData['order_id'],
                'dateTime' => now()->format('Y-m-d'),
                'requestType' => 'T',
            ],

            'consumer' => [
                'mobileNumber' => $paymentData['phone'],
                'emailID' => $paymentData['email'],
                'accountNo' => '',
            ],
        ];

        $jsonData = json_encode($data);

        if ($jsonData === false) {
            throw new Exception('Unable to create Worldline request JSON.');
        }

        // Encrypt request using AES-128-CBC.
        $encryptedData = $this->encryptJSON(
            $jsonData,
            $key,
            $iv
        );

        // Worldline/TPSL endpoint.
        $endpoint = 'https://www.tpsl-india.in/PaymentGateway/merchant2.pg/'
            .$mid;

        // Send encrypted request to Worldline.
        $response = Http::timeout(30)
            ->withBody($encryptedData, 'text/plain')
            ->post($endpoint);

        if (! $response->successful()) {
            throw new Exception(
                'Worldline payment gateway returned HTTP status '
                .$response->status()
            );
        }

        $encryptedResponse = trim($response->body());

        if ($encryptedResponse === '') {
            throw new Exception(
                'No response received from Worldline payment gateway.'
            );
        }

        // Decrypt Worldline response.
        $decryptedData = $this->decryptAesHex(
            $encryptedResponse,
            $key,
            $iv
        );

        if ($decryptedData === false || $decryptedData === '') {
            throw new Exception(
                'Unable to decrypt Worldline response.'
            );
        }

        $decodedResponse = json_decode(
            $decryptedData,
            true
        );

        if (! is_array($decodedResponse)) {
            throw new Exception(
                'Invalid JSON response received from Worldline.'
            );
        }

        /*
         * Worldline returns the bank authentication URL here.
         */
        $bankAcsUrl = $decodedResponse['paymentMethod']['aCS']['bankAcsUrl']
            ?? null;

        return [
            'response' => $decodedResponse,
            'bank_acs_url' => $bankAcsUrl,
        ];
    }

    /**
     * Encrypt data using AES-128-CBC and return hexadecimal string.
     *
     * Matches the old CodeIgniter encryptJSON() implementation.
     */
    private function encryptJSON(
        string $data,
        string $key,
        string $iv
    ): string {
        $encryptedData = openssl_encrypt(
            $data,
            'AES-128-CBC',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($encryptedData === false) {
            throw new Exception(
                'Worldline request encryption failed.'
            );
        }

        return bin2hex($encryptedData);
    }

    /**
     * Decrypt hexadecimal AES-128-CBC response.
     *
     * Matches the old CodeIgniter decryptAesHex() implementation.
     */
    public function decryptAesHex(
        string $response,
        string $key,
        string $iv
    ): string {
        if (! ctype_xdigit($response) || strlen($response) % 2 !== 0) {
            throw new Exception(
                'Invalid hexadecimal response from Worldline.'
            );
        }

        $decryptedData = openssl_decrypt(
            hex2bin($response),
            'aes-128-cbc',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($decryptedData === false) {
            throw new Exception(
                'Worldline response decryption failed.'
            );
        }

        return $decryptedData;
    }
}
