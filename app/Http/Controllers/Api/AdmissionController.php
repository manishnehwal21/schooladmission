<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Services\SmartMailer;
use App\Http\Services\WhatsAppService;
use App\Models\Admission;
use App\Models\AdmissionUser;
use App\Models\Enquiry;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class AdmissionController extends Controller
{
    /*
     * |--------------------------------------------------------------------------
     * | Get Registration Details
     * |--------------------------------------------------------------------------
     * |
     * | GET:
     * | /api/admission/registration/{narId}
     * |
     */

    public function getRegistrationDetails($narId)
    {
        $registration = Admission::where(
            'nar_id',
            $narId
        )->get();

        return response()->json([
            'success' => true,
            'data' => $registration
        ]);
    }

    /*
     * |--------------------------------------------------------------------------
     * | Create Registration
     * |--------------------------------------------------------------------------
     * |
     * | POST:
     * | /api/admission/registration
     * |
     */

    public function createRegistration(Request $request)
    {
        $validated = $request->validate([
            'parent_name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone_no' => 'nullable|string|max:20',
        ]);

        /*
         * |--------------------------------------------------------------------------
         * | At least Email OR Mobile is required
         * |--------------------------------------------------------------------------
         */

        if (
            empty($validated['email']) &&
            empty($validated['phone_no'])
        ) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Please provide either email or phone number.'
            ], 422);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Check Existing Registration
         * |--------------------------------------------------------------------------
         */

        $registration = null;

        if (!empty($validated['email'])) {
            $registration = Admission::where(
                'email',
                $validated['email']
            )->first();
        }

        if (
            !$registration &&
            !empty($validated['phone_no'])
        ) {
            $registration = Admission::where(
                'phone_no',
                $validated['phone_no']
            )->first();
        }

        /*
         * |--------------------------------------------------------------------------
         * | Create Registration Only If It Does Not Exist
         * |--------------------------------------------------------------------------
         */

        if (!$registration) {
            $registration = Admission::create([
                'parent_name' =>
                    $validated['parent_name'],
                'email' =>
                    $validated['email'] ?? ' ',
                'phone_no' =>
                    $validated['phone_no'] ?? ' ',
                'date' =>
                    now()->toDateString(),
            ]);

            $created = true;
        } else {
            $created = false;
        }

        return response()->json([
            'success' => true,
            'message' =>
                $created
                    ? 'Registration created successfully.'
                    : 'Registration already exists.',
            'data' =>
                $registration
        ], $created ? 201 : 200);
    }

    /*
     * |--------------------------------------------------------------------------
     * | Send OTP / Login
     * |--------------------------------------------------------------------------
     * |
     * | POST:
     * | /api/admission/send-otp
     * |
     * | IMPORTANT:
     * |
     * | NEW USER:
     * |     Generate first OTP.
     * |
     * | EXISTING USER:
     * |     DO NOT generate a new OTP.
     * |     DO NOT update password.
     * |     DO NOT send WhatsApp OTP.
     * |
     * | The existing user's current password/OTP remains unchanged.
     * |
     */

    public function sendOtp(Request $request)
    {
        /*
         * |--------------------------------------------------------------------------
         * | Prepare Request
         * |--------------------------------------------------------------------------
         */

        $requestData = $request->all();

        /*
         * |--------------------------------------------------------------------------
         * | Detect Type Automatically
         * |--------------------------------------------------------------------------
         */

        if (empty($requestData['type'])) {
            if (!empty($requestData['email'])) {
                $requestData['type'] = 'email';

                $requestData['value'] =
                    $requestData['email'];
            } elseif (!empty($requestData['mobile'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['mobile'];
            } elseif (!empty($requestData['phone_no'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['phone_no'];
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Detect Value
         * |--------------------------------------------------------------------------
         */

        if (
            empty($requestData['value']) &&
            !empty($requestData['email'])
        ) {
            $requestData['value'] =
                $requestData['email'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['mobile'])
        ) {
            $requestData['value'] =
                $requestData['mobile'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['phone_no'])
        ) {
            $requestData['value'] =
                $requestData['phone_no'];
        }

        $request->replace($requestData);

        /*
         * |--------------------------------------------------------------------------
         * | Validate Request
         * |--------------------------------------------------------------------------
         */

        $validated = $request->validate([
            'type' =>
                'required|in:mobile,email',
            'value' =>
                'required|string',
            'parent_name' =>
                'nullable|string|max:255',
            'school_id' =>
                'nullable|integer',
        ]);

        /*
         * |--------------------------------------------------------------------------
         * | Get Values
         * |--------------------------------------------------------------------------
         */

        $type =
            $validated['type'];

        $value =
            trim($validated['value']);

        $schoolId =
            $validated['school_id'] ?? null;

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Mobile
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $value =
                $this->normalizeMobileNumber(
                    $value
                );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find School
         * |--------------------------------------------------------------------------
         */

        $school = null;

        if ($schoolId !== null) {
            $school =
                DB::table('school_settings')
                    ->where(
                        'school_id',
                        $schoolId
                    )
                    ->where(
                        'is_active',
                        'Y'
                    )
                    ->first();

            if (!$school) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'School not found.'
                ], 404);
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find Existing Registration
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $phoneCandidates = [
                $value,
                '91' . $value,
                '+91' . $value,
            ];

            $registration = Admission::whereIn(
                'phone_no',
                $phoneCandidates
            )->first();
        } else {
            $registration =
                Admission::where(
                    'email',
                    $value
                )->first();
        }

        /*
         * |--------------------------------------------------------------------------
         * | Create Registration If It Does Not Exist
         * |--------------------------------------------------------------------------
         */

        if (!$registration) {
            if (
                empty(
                    $validated['parent_name']
                )
            ) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'Parent name is required for new registration.'
                ], 422);
            }

            $registration =
                Admission::create([
                    'parent_name' =>
                        $validated['parent_name'],
                    'email' =>
                        $type === 'email'
                            ? $value
                            : ' ',
                    'phone_no' =>
                        $type === 'mobile'
                            ? $value
                            : ' ',
                    'date' =>
                        now()->toDateString(),
                ]);
        }

        /*
         * |--------------------------------------------------------------------------
         * | CHECK EXISTING USER
         * |--------------------------------------------------------------------------
         * |
         * | IMPORTANT:
         * |
         * | This is the main change.
         * |
         * | If the user already exists:
         * |
         * | - Do NOT generate OTP
         * | - Do NOT update password
         * | - Do NOT send WhatsApp
         * |
         * | The user should use the existing OTP/password.
         * |
         */

        $existingUser =
            AdmissionUser::where(
                'user_id',
                $value
            )->first();

        if ($existingUser) {
            Log::info(
                'Existing Admission User Login - Existing Password Will Be Used',
                [
                    'user_id' =>
                        $value,
                    'nar_id' =>
                        $existingUser->nar_id,
                    'IsVerify' =>
                        $existingUser->IsVerify,
                ]
            );

            return response()->json([
                'success' =>
                    true,
                'message' =>
                    'Existing user found. Please use your existing OTP/password.',
                'is_existing_user' =>
                    true,
                'otp_sent' =>
                    false,
                'nar_id' =>
                    $existingUser->nar_id,
            ]);
        }

        /*
         * |--------------------------------------------------------------------------
         * | NEW USER
         * |--------------------------------------------------------------------------
         * |
         * | Only a NEW user receives a first OTP.
         * |
         */

        $otp =
            random_int(
                10000,
                99999
            );

        /*
         * |--------------------------------------------------------------------------
         * | Create New OTP User
         * |--------------------------------------------------------------------------
         */

        $user =
            $this->createNewOtpUser(
                $value,
                $otp,
                $registration->nar_id
            );

        /*
         * |--------------------------------------------------------------------------
         * | Send WhatsApp OTP
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $whatsappResult =
                $this->sendAdmissionWhatsappOtp(
                    $value,
                    $otp,
                    'send'
                );

            if (
                !$whatsappResult['success']
            ) {
                Log::error(
                    'Admission WhatsApp OTP Failed',
                    [
                        'phone' =>
                            $value,
                        'otp' =>
                            $otp,
                        'response' =>
                            $whatsappResult['raw_response']
                    ]
                );
            }
        }
        /*
         * |--------------------------------------------------------------------------
         * | Send Email OTP
         * |--------------------------------------------------------------------------
         */ elseif ($type === 'email') {
            $smartMailer =
                new SmartMailer();

            $smartMailer->send(
                $value,
                'School Admission OTP - '
                    . (
                        $school->institute_name
                            ?? 'School'
                    ),
                'emails.admission-otp',
                [
                    'otp' =>
                        $otp,
                    'parentName' =>
                        $registration->parent_name,
                    'schoolName' =>
                        $school->institute_name
                            ?? 'School',
                ]
            );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Response For NEW User
         * |--------------------------------------------------------------------------
         */

        return response()->json([
            'success' =>
                true,
            'message' =>
                'OTP generated and sent successfully.',
            'is_existing_user' =>
                false,
            'otp_sent' =>
                true,
            'nar_id' =>
                $registration->nar_id,

            /*
             * Remove this in production.
             */
            'otp' =>
                $otp,
        ]);
    }

    /*
     * |--------------------------------------------------------------------------
     * | CREATE NEW OTP USER
     * |--------------------------------------------------------------------------
     * |
     * | This method is ONLY used for a new user.
     * |
     * | Existing users are NOT updated here.
     * |
     */

    private function createNewOtpUser(
        string $userId,
        int $otp,
        $narId
    ) {
        $newUserData = [
            'user_id' =>
                $userId,
            'password' =>
                $otp,
            'otp_generated_at' =>
                now(),
            'nar_id' =>
                $narId,
            'IsDelete' =>
                'N',
            'IsVerify' =>
                'N',
            'special_user' =>
                'N',
        ];

        /*
         * |--------------------------------------------------------------------------
         * | Insert Only
         * |--------------------------------------------------------------------------
         * |
         * | user_id is UNIQUE.
         * |
         * | insertOrIgnore prevents duplicate-entry error if another request
         * | creates the same user at nearly the same time.
         * |
         */

        DB::table('new_adm_user_master')
            ->insertOrIgnore(
                $newUserData
            );

        /*
         * |--------------------------------------------------------------------------
         * | Get User
         * |--------------------------------------------------------------------------
         */

        $user =
            AdmissionUser::where(
                'user_id',
                $userId
            )->first();

        Log::info(
            'New Admission User OTP Created',
            [
                'user_id' =>
                    $userId,
                'otp' =>
                    $otp,
                'nar_id' =>
                    $user
                        ? $user->nar_id
                        : $narId,
            ]
        );

        return $user;
    }

    /*
     * |--------------------------------------------------------------------------
     * | Verify OTP / Password
     * |--------------------------------------------------------------------------
     * |
     * | POST:
     * | /api/admission/verify-otp
     * |
     * | IMPORTANT:
     * |
     * | Existing verified users must also be allowed to login using their
     * | permanent password.
     * |
     * | Therefore we DO NOT require:
     * |
     * | IsVerify = N
     * |
     * | anymore.
     * |
     */

    public function verifyOtp(Request $request)
    {
        $requestData = $request->all();

        /*
         * |--------------------------------------------------------------------------
         * | Detect Type
         * |--------------------------------------------------------------------------
         */

        if (empty($requestData['type'])) {
            if (!empty($requestData['email'])) {
                $requestData['type'] = 'email';

                $requestData['value'] =
                    $requestData['email'];
            } elseif (!empty($requestData['mobile'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['mobile'];
            } elseif (!empty($requestData['phone_no'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['phone_no'];
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Detect Value
         * |--------------------------------------------------------------------------
         */

        if (
            empty($requestData['value']) &&
            !empty($requestData['email'])
        ) {
            $requestData['value'] =
                $requestData['email'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['mobile'])
        ) {
            $requestData['value'] =
                $requestData['mobile'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['phone_no'])
        ) {
            $requestData['value'] =
                $requestData['phone_no'];
        }

        $request->replace($requestData);

        /*
         * |--------------------------------------------------------------------------
         * | Validate
         * |--------------------------------------------------------------------------
         */

        $validated =
            $request->validate([
                'type' =>
                    'required|in:mobile,email',
                'value' =>
                    'required|string',
                'otp' =>
                    'required|digits:5',
            ],
                [
                    'otp.required' => 'The OTP field is required.',
                    'otp.digits' => 'The OTP field must be 5 digits.',
                ]);

        $type =
            $validated['type'];

        $value =
            trim($validated['value']);

        $otp =
            $validated['otp'];

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Mobile
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $value =
                $this->normalizeMobileNumber(
                    $value
                );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find Registration
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $registration =
                Admission::where(
                    'phone_no',
                    $value
                )->first();
        } else {
            $registration =
                Admission::where(
                    'email',
                    $value
                )->first();
        }

        if (!$registration) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Registration not found.'
            ], 404);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find User By Current Password
         * |--------------------------------------------------------------------------
         * |
         * | IMPORTANT:
         * |
         * | We only check:
         * |
         * | user_id
         * | password
         * | IsDelete = N
         * |
         * | We do NOT check IsVerify = N.
         * |
         * | Therefore:
         * |
         * | First OTP -> works
         * | Permanent password -> works
         * | Resent OTP -> new password works
         * |
         */

        $user =
            AdmissionUser::where(
                'user_id',
                $value
            )
                ->where(
                    'password',
                    $otp
                )
                ->where(
                    'IsDelete',
                    'N'
                )
                ->first();

        /*
         * |--------------------------------------------------------------------------
         * | Invalid OTP / Password
         * |--------------------------------------------------------------------------
         */

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Invalid OTP/password.'
            ], 401);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Mark User Verified
         * |--------------------------------------------------------------------------
         * |
         * | If the user is already verified, this simply keeps it as Y.
         * |
         */

        if ($user->IsVerify !== 'Y') {
            $user->update([
                'IsVerify' =>
                    'Y'
            ]);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Success
         * |--------------------------------------------------------------------------
         */

        return response()->json([
            'success' =>
                true,
            'message' =>
                'OTP/password verified successfully.',
            'nar_id' =>
                $registration->nar_id,
            'data' =>
                $registration
        ]);
    }

    /*
     * |--------------------------------------------------------------------------
     * | RESEND OTP
     * |--------------------------------------------------------------------------
     * |
     * | POST:
     * | /api/admission/resend-otp
     * |
     * | IMPORTANT:
     * |
     * | This is the ONLY method that generates a new OTP for an existing user.
     * |
     * | New OTP:
     * |
     * | 1. Generate
     * | 2. Replace password in new_adm_user_master
     * | 3. Update otp_generated_at
     * | 4. Set IsVerify = N
     * | 5. Send WhatsApp/Email
     * |
     */

    public function resendOtp(Request $request)
    {
        $requestData = $request->all();

        /*
         * |--------------------------------------------------------------------------
         * | Detect Type
         * |--------------------------------------------------------------------------
         */

        if (empty($requestData['type'])) {
            if (!empty($requestData['email'])) {
                $requestData['type'] = 'email';

                $requestData['value'] =
                    $requestData['email'];
            } elseif (!empty($requestData['mobile'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['mobile'];
            } elseif (!empty($requestData['phone_no'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['phone_no'];
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Detect Value
         * |--------------------------------------------------------------------------
         */

        if (
            empty($requestData['value']) &&
            !empty($requestData['email'])
        ) {
            $requestData['value'] =
                $requestData['email'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['mobile'])
        ) {
            $requestData['value'] =
                $requestData['mobile'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['phone_no'])
        ) {
            $requestData['value'] =
                $requestData['phone_no'];
        }

        $request->replace($requestData);

        /*
         * |--------------------------------------------------------------------------
         * | Validate
         * |--------------------------------------------------------------------------
         */

        $validated =
            $request->validate([
                'type' =>
                    'required|in:mobile,email',
                'value' =>
                    'required|string',
                'school_id' =>
                    'nullable|integer',
            ]);

        $type =
            $validated['type'];

        $value =
            trim($validated['value']);

        $schoolId =
            $validated['school_id'] ?? null;

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Mobile
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $value =
                $this->normalizeMobileNumber(
                    $value
                );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find School
         * |--------------------------------------------------------------------------
         */

        $school = null;

        if ($schoolId !== null) {
            $school =
                DB::table('school_settings')
                    ->where(
                        'school_id',
                        $schoolId
                    )
                    ->where(
                        'is_active',
                        'Y'
                    )
                    ->first();

            if (!$school) {
                return response()->json([
                    'success' => false,
                    'message' =>
                        'School not found.'
                ], 404);
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find Registration
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $registration =
                Admission::where(
                    'phone_no',
                    $value
                )->first();
        } else {
            $registration =
                Admission::where(
                    'email',
                    $value
                )->first();
        }

        if (!$registration) {
            return response()->json([
                'success' => false,
                'message' =>
                    'User registration not found.'
            ], 404);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find Existing User
         * |--------------------------------------------------------------------------
         */

        $user =
            AdmissionUser::where(
                'user_id',
                $value
            )->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' =>
                    'User account not found.'
            ], 404);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Generate NEW OTP
         * |--------------------------------------------------------------------------
         */

        $otp =
            random_int(
                10000,
                99999
            );

        /*
         * |--------------------------------------------------------------------------
         * | Update Existing User
         * |--------------------------------------------------------------------------
         * |
         * | This replaces the old OTP/password.
         * |
         */

        $user->update([
            'password' =>
                $otp,
            'otp_generated_at' =>
                now(),
            'IsDelete' =>
                'N',
            'IsVerify' =>
                'N',
        ]);

        Log::info(
            'Admission Resend OTP - Password Updated',
            [
                'user_id' =>
                    $value,
                'otp' =>
                    $otp,
                'nar_id' =>
                    $user->nar_id,
            ]
        );

        /*
         * |--------------------------------------------------------------------------
         * | Send WhatsApp OTP
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $whatsappResult =
                $this->sendAdmissionWhatsappOtp(
                    $value,
                    $otp,
                    'resend'
                );

            if (
                !$whatsappResult['success']
            ) {
                Log::error(
                    'Resend WhatsApp OTP Failed',
                    [
                        'phone' =>
                            $value,
                        'otp' =>
                            $otp,
                        'response' =>
                            $whatsappResult['raw_response']
                    ]
                );

                return response()->json([
                    'success' =>
                        false,
                    'message' =>
                        'OTP generated but WhatsApp delivery failed.',
                    'nar_id' =>
                        $registration->nar_id,
                ], 500);
            }

            Log::info(
                'Resend WhatsApp OTP Successfully Accepted',
                [
                    'phone' =>
                        $value,
                    'otp' =>
                        $otp,
                    'message_id' =>
                        $whatsappResult['message_id'],
                    'provider_response' =>
                        $whatsappResult['provider_response'],
                ]
            );
        }
        /*
         * |--------------------------------------------------------------------------
         * | Send Email OTP
         * |--------------------------------------------------------------------------
         */ elseif ($type === 'email') {
            $smartMailer =
                new SmartMailer();

            $smartMailer->send(
                $value,
                'New School Admission OTP - '
                    . (
                        $school->institute_name
                            ?? 'School'
                    ),
                'emails.admission-otp',
                [
                    'otp' =>
                        $otp,
                    'parentName' =>
                        $registration->parent_name,
                    'schoolName' =>
                        $school->institute_name
                            ?? 'School',
                ]
            );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Response
         * |--------------------------------------------------------------------------
         */

        return response()->json([
            'success' =>
                true,
            'message' =>
                'New OTP generated and sent successfully.',
            'is_existing_user' =>
                true,
            'otp_sent' =>
                true,
            'nar_id' =>
                $registration->nar_id,

            /*
             * Remove this in production.
             */
            'otp' =>
                $otp,
        ]);
    }

    /*
     * |--------------------------------------------------------------------------
     * | SEND ADMISSION WHATSAPP OTP
     * |--------------------------------------------------------------------------
     */

    private function sendAdmissionWhatsappOtp(
        string $phone,
        int $otp,
        string $action = 'send'
    ): array {
        /*
         * |--------------------------------------------------------------------------
         * | Normalize Phone
         * |--------------------------------------------------------------------------
         */

        $phone =
            $this->normalizeMobileNumber(
                $phone
            );

        /*
         * |--------------------------------------------------------------------------
         * | WhatsApp Message
         * |--------------------------------------------------------------------------
         */

        $message =
            "Dear Parent,\n";

        $message .=
            'Your OTP for School Admission is: '
            . $otp
            . ".\n";

        $message .=
            "Please check the school application for more details.\n";

        $message .=
            '– Evolvu';

        /*
         * |--------------------------------------------------------------------------
         * | Send WhatsApp
         * |--------------------------------------------------------------------------
         */

        try {
            $result =
                app(
                    WhatsAppService::class
                )->sendTextMessage(
                    $phone,
                    null,
                    [$message]
                );
        } catch (\Throwable $e) {
            Log::error(
                'WhatsApp OTP Exception',
                [
                    'action' =>
                        $action,
                    'phone' =>
                        $phone,
                    'otp' =>
                        $otp,
                    'error' =>
                        $e->getMessage(),
                ]
            );

            return [
                'success' =>
                    false,
                'message_id' =>
                    null,
                'provider_response' =>
                    null,
                'raw_response' =>
                    $e->getMessage(),
            ];
        }

        /*
         * |--------------------------------------------------------------------------
         * | Log Provider Response
         * |--------------------------------------------------------------------------
         */

        Log::info(
            'WhatsApp OTP Provider Response',
            [
                'action' =>
                    $action,
                'phone' =>
                    $phone,
                'otp' =>
                    $otp,
                'response' =>
                    $result,
            ]
        );

        /*
         * |--------------------------------------------------------------------------
         * | Extract Provider Response
         * |--------------------------------------------------------------------------
         */

        $providerResponse =
            $result['response']['response']
                ?? $result['response']
                ?? $result;

        /*
         * |--------------------------------------------------------------------------
         * | Extract Status
         * |--------------------------------------------------------------------------
         */

        $status =
            $providerResponse['status']
                ?? null;

        /*
         * |--------------------------------------------------------------------------
         * | Extract Message ID
         * |--------------------------------------------------------------------------
         */

        $messageId =
            $providerResponse['id']
                ?? null;

        /*
         * |--------------------------------------------------------------------------
         * | Check Success
         * |--------------------------------------------------------------------------
         */

        $success =
            (
                $status === 'success' &&
                !empty($messageId)
            );

        /*
         * |--------------------------------------------------------------------------
         * | Save WhatsApp Log
         * |--------------------------------------------------------------------------
         */

        if ($success) {
            try {
                DB::table(
                    'redington_webhook_details'
                )->insert([
                    'wa_id' =>
                        $messageId,
                    'phone_no' =>
                        $phone,
                    'message_type' =>
                        'admission_otp',
                    'message' =>
                        $message,
                    'status' =>
                        null,
                    'sms_sent' =>
                        'N',
                    'stu_teacher_id' =>
                        null,
                    'notice_id' =>
                        null,
                    'created_at' =>
                        now(),
                    'updated_at' =>
                        now(),
                ]);
            } catch (\Throwable $e) {
                Log::error(
                    'WhatsApp OTP Log Insert Failed',
                    [
                        'phone' =>
                            $phone,
                        'message_id' =>
                            $messageId,
                        'error' =>
                            $e->getMessage(),
                    ]
                );
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Return Result
         * |--------------------------------------------------------------------------
         */

        return [
            'success' =>
                $success,
            'message_id' =>
                $messageId,
            'provider_response' =>
                $providerResponse,
            'raw_response' =>
                $result,
        ];
    }

    /*
     * |--------------------------------------------------------------------------
     * | Normalize Mobile Number
     * |--------------------------------------------------------------------------
     */

    private function normalizeMobileNumber(
        string $phone
    ): string {
        $phone =
            trim($phone);

        /*
         * |--------------------------------------------------------------------------
         * | Remove spaces, +, -, brackets, etc.
         * |--------------------------------------------------------------------------
         */

        $phone =
            preg_replace(
                '/[^0-9]/',
                '',
                $phone
            );

        /*
         * |--------------------------------------------------------------------------
         * | Remove Indian country code
         * |--------------------------------------------------------------------------
         */

        if (
            strlen($phone) === 12 &&
            substr($phone, 0, 2) === '91'
        ) {
            $phone =
                substr(
                    $phone,
                    2
                );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Validate Indian Mobile
         * |--------------------------------------------------------------------------
         */

        if (
            strlen($phone) !== 10 ||
            !preg_match(
                '/^[6-9][0-9]{9}$/',
                $phone
            )
        ) {
            throw new \InvalidArgumentException(
                'Invalid mobile number.'
            );
        }

        return $phone;
    }

    /*
     * |--------------------------------------------------------------------------
     * | Get Classes
     * |--------------------------------------------------------------------------
     * |
     * | GET:
     * | /api/admission/classes
     * |
     */

    public function getClasses(Request $request)
    {
        $validated = $request->validate([
            'nar_id' => 'sometimes|required|integer',
        ]);

        $today = now()->toDateString();
        $classes = $this
            ->admissionClassesQuery($validated['nar_id'] ?? null)
            ->leftJoin('bank_account_name as bank', 'new_admission_class.account_id', '=', 'bank.id')
            ->where('new_admission_class.start_date', '<=', $today)
            ->where('new_admission_class.end_date', '>=', $today)
            ->select(
                'class.class_id',
                'class.name',
                'class.name_numeric',
                'class.academic_yr',
                'new_admission_class.application_form_fee',
                'new_admission_class.type',
                'new_admission_class.age_start_date',
                'new_admission_class.age_end_date',
                'new_admission_class.account_id',
                'bank.account_name as bank_account_name'
            )
            ->orderBy('class.name')
            ->get();

        return response()->json([
            'success' =>
                true,
            'data' =>
                $classes
        ]);
    }

    public function getClassTypes(Request $request)
    {
        $validated = $request->validate([
            'classname' => 'required|string|max:255',
            'academic_yr' => 'nullable|string|max:20',
        ]);

        $className = trim($validated['classname']);
        $query = $this
            ->admissionClassesQuery(null)
            ->whereRaw('LOWER(class.name) = LOWER(?)', [$className]);

        // Keep the choices for a single intake even when several years are published.
        $year = $validated['academic_yr'] ?? (clone $query)->max('class.academic_yr');
        $query
            ->where('class.academic_yr', $year)
            ->whereRaw("TRIM(new_admission_class.type) <> ''");

        $types = (clone $query)
            ->selectRaw('TRIM(new_admission_class.type) AS admission_type')
            ->distinct()
            ->orderBy('admission_type')
            ->pluck('admission_type');

        // Keep each age range in the rows, even when multiple rows share a type.
        $rows = $query
            ->orderByRaw('TRIM(new_admission_class.type)')
            ->get(['new_admission_class.*', 'class.name']);

        return response()->json([
            'success' => true,
            'data' => [
                'classname' => $className,
                'academic_yr' => $year,
                'types' => $types,
                'rows' => $rows,
            ],
        ]);
    }

    public function getClassesForUser(Request $request)
    {
        $validated = $request->validate([
            'nar_id' => 'required|integer',
        ]);

        $isSpecial = AdmissionUser::where('nar_id', $validated['nar_id'])
            ->where('special_user', 'Y')
            ->where('IsDelete', 'N')
            ->exists();

        $today = now()->toDateString();

        $query = $this->admissionClassesQuery($validated['nar_id']);

        // Normal user only: check start and end date
        if (!$isSpecial) {
            $query
                ->where('new_admission_class.start_date', '<=', $today)
                ->where('new_admission_class.end_date', '>=', $today);
        }

        $classes = $query
            ->select(
                'class.class_id',
                'class.name',
                'class.name_numeric',
                'class.academic_yr',
                'new_admission_class.application_form_fee',
                'new_admission_class.type',
                'new_admission_class.start_date',
                'new_admission_class.end_date',
                'new_admission_class.age_start_date',
                'new_admission_class.age_end_date'
            )
            ->orderBy('class.name')
            ->get();

        return response()->json([
            'success' => true,
            'special_user' => $isSpecial,
            'data' => $classes,
        ]);
    }

    private function admissionClassesQuery(?int $narId): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('class')
            ->join('new_admission_class', function ($join) {
                $join->on('class.class_id', '=', 'new_admission_class.class_id');
                $join->on('class.academic_yr', '=', 'new_admission_class.academic_yr');
            })
            ->where('new_admission_class.publish', 'Y');

        return $query;
    }

    /*
     * |--------------------------------------------------------------------------
     * | Get Admission Form Fee
     * |--------------------------------------------------------------------------
     * |
     * | GET:
     * | /api/admission/form-fee
     * |
     */

    public function getFormFee(
        Request $request
    ) {
        $validated =
            $request->validate([
                'class_id' =>
                    'required|integer',
                'academic_yr' =>
                    'required|string',
                'type' =>
                    'nullable|string',
            ]);

        $query =
            DB::table(
                'new_admission_class'
            )
                ->where(
                    'class_id',
                    $validated['class_id']
                )
                ->where(
                    'academic_yr',
                    $validated['academic_yr']
                )
                ->where(
                    'publish',
                    'Y'
                );

        if (
            !empty(
                $validated['type']
            )
        ) {
            $query->where(
                'type',
                $validated['type']
            );
        }

        $admissionClass =
            $query->first();

        if (!$admissionClass) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Admission form fee not found.'
            ], 404);
        }

        return response()->json([
            'success' =>
                true,
            'data' => [
                'class_id' =>
                    $admissionClass->class_id,
                'type' =>
                    $admissionClass->type,
                'academic_yr' =>
                    $admissionClass->academic_yr,
                'form_fee' =>
                    $admissionClass->application_form_fee,
            ]
        ]);
    }

    public function getDashboard(Request $request)
    {
        /*
         * |--------------------------------------------------------------------------
         * | Validate nar_id
         * |--------------------------------------------------------------------------
         */

        $validated = $request->validate([
            'nar_id' => 'required|integer',
        ]);

        $narId = $validated['nar_id'];

        /*
         * |--------------------------------------------------------------------------
         * | Count Admission Forms
         * |--------------------------------------------------------------------------
         */

        $formsCount = DB::table('online_admission_form')
            ->where('nar_id', $narId)
            ->distinct('form_id')
            ->count('form_id');

        /*
         * |--------------------------------------------------------------------------
         * | Count Enquiries
         * |--------------------------------------------------------------------------
         */

        $enquiriesCount = Enquiry::where('nar_id', $narId)->count();

        /*
         * |--------------------------------------------------------------------------
         * | Total Amount Paid
         * |--------------------------------------------------------------------------
         * |
         * | S = Successful payment
         * |
         * | We only count successful payments.
         * |
         */

        $totalAmountPaid = DB::table('online_admfee')
            ->join(
                'online_admission_form',
                'online_admfee.form_id',
                '=',
                'online_admission_form.form_id'
            )
            ->where(
                'online_admission_form.nar_id',
                $narId
            )
            ->where(
                'online_admfee.status',
                'S'
            )
            ->sum(
                'online_admfee.amount'
            );

        /*
         * |--------------------------------------------------------------------------
         * | Format Amount
         * |--------------------------------------------------------------------------
         */

        $totalAmountPaid = number_format(
            (float) $totalAmountPaid,
            2,
            '.',
            ''
        );

        /*
         * |--------------------------------------------------------------------------
         * | Get Admission Applications
         * |--------------------------------------------------------------------------
         * |
         * | IMPORTANT:
         * |
         * | We DO NOT join online_admfee here.
         * |
         * | The reason is that one form can have multiple payment attempts.
         * |
         * | Example:
         * |
         * | A
         * | A
         * | S
         * | A
         * |
         * | A normal LEFT JOIN would create 4 application rows.
         * |
         */

        $applications = DB::table('online_admission_form as forms')
            ->leftJoin('online_adm_interview_schedule as schedule', function ($join) {
                // Keep one application row if an interview was rescheduled.
                $join->where('schedule.oadm_int_schedule_id', '=', function ($query) {
                    $query
                        ->from('online_adm_interview_schedule as slots')
                        ->selectRaw('MAX(slots.oadm_int_schedule_id)')
                        ->whereColumn('slots.form_id', 'forms.form_id')
                        ->whereColumn('slots.academic_yr', 'forms.academic_yr');
                });
            })
            ->where('forms.nar_id', $narId)
            ->select(
                'forms.form_id',
                'forms.first_name',
                'forms.mid_name',
                'forms.last_name',
                'forms.class_id',
                'forms.academic_yr',
                'forms.admission_form_status',
                'schedule.interview_date',
                'schedule.interview_time_from',
                'schedule.interview_time_to'
            )
            ->orderByDesc('forms.form_id')
            ->get();

        /*
         * |--------------------------------------------------------------------------
         * | Get All Payments For These Applications
         * |--------------------------------------------------------------------------
         */

        $formIds = $applications
            ->pluck('form_id')
            ->unique()
            ->values();

        $payments = collect();

        if ($formIds->isNotEmpty()) {
            $payments = DB::table('online_admfee')
                ->whereIn(
                    'form_id',
                    $formIds
                )
                ->select(
                    'form_id',
                    'status',
                    'OrderId',
                    'amount',
                    'payment_date'
                )
                ->get()
                ->groupBy(
                    'form_id'
                );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Prepare Application Data
         * |--------------------------------------------------------------------------
         */

        $applications = $applications->map(
            function ($application) use ($payments, $narId) {
                /*
                 * |--------------------------------------------------------------------------
                 * | Get Payments For This Form
                 * |--------------------------------------------------------------------------
                 */

                $formPayments =
                    $payments->get(
                        $application->form_id,
                        collect()
                    );

                /*
                 * |--------------------------------------------------------------------------
                 * | Select The Correct Payment
                 * |--------------------------------------------------------------------------
                 * |
                 * | Priority:
                 * |
                 * | 1. S = Success
                 * | 2. F = Failed
                 * | 3. A = Attempted
                 * |
                 * | This means if ANY successful payment exists,
                 * | the dashboard will show Success.
                 * |
                 */

                $payment = $formPayments
                    ->sortBy(function ($item) {
                        if ($item->status === 'S') {
                            return 1;
                        }

                        if ($item->status === 'F') {
                            return 2;
                        }

                        if ($item->status === 'A') {
                            return 3;
                        }

                        return 4;
                    })
                    ->first();

                /*
                 * |--------------------------------------------------------------------------
                 * | Default Payment Values
                 * |--------------------------------------------------------------------------
                 */

                $paymentDbStatus =
                    $payment->status ?? null;

                $orderId =
                    $payment->OrderId ?? null;

                $paymentAmount =
                    $payment->amount ?? null;

                $paymentDate =
                    $payment->payment_date ?? null;

                /*
                 * |--------------------------------------------------------------------------
                 * | Dashboard Payment Status
                 * |--------------------------------------------------------------------------
                 */

                if ($paymentDbStatus === 'S') {
                    $paymentStatus = 'Success';
                } elseif ($paymentDbStatus === 'F') {
                    $paymentStatus = 'Failed';
                } else {
                    $paymentStatus = '-';
                }

                /*
                 * |--------------------------------------------------------------------------
                 * | Download Permission
                 * |--------------------------------------------------------------------------
                 */

                $isPaymentSuccessful =
                    $paymentStatus === 'Success';

                /*
                 * |--------------------------------------------------------------------------
                 * | Student Name
                 * |--------------------------------------------------------------------------
                 */

                $studentName = trim(
                    implode(
                        ' ',
                        array_filter([
                            $application->first_name,
                            $application->mid_name,
                            $application->last_name,
                        ])
                    )
                );

                /*
                 * |--------------------------------------------------------------------------
                 * | Return Application
                 * |--------------------------------------------------------------------------
                 */

                return [
                    /*
                     * |--------------------------------------------------------------------------
                     * | Application Details
                     * |--------------------------------------------------------------------------
                     */
                    'form_id' =>
                        $application->form_id,
                    'student_name' =>
                        $studentName,
                    'first_name' =>
                        $application->first_name,
                    'mid_name' =>
                        $application->mid_name,
                    'last_name' =>
                        $application->last_name,
                    'class_id' =>
                        $application->class_id,
                    'academic_yr' =>
                        $application->academic_yr,
                    'admission_form_status' =>
                        $application->admission_form_status,
                    'interview_date' => $application->interview_date,
                    'interview_time_from' => $application->interview_time_from,
                    'interview_time_to' => $application->interview_time_to,

                    /*
                     * |--------------------------------------------------------------------------
                     * | Payment Status
                     * |--------------------------------------------------------------------------
                     */
                    'payment_status' =>
                        $paymentStatus,

                    /*
                     * |--------------------------------------------------------------------------
                     * | Actual Database Status
                     * |--------------------------------------------------------------------------
                     * |
                     * | S / F / A
                     * |
                     */
                    'payment_db_status' =>
                        $paymentDbStatus,

                    /*
                     * |--------------------------------------------------------------------------
                     * | Payment Details
                     * |--------------------------------------------------------------------------
                     */
                    'order_id' =>
                        $orderId,
                    'payment_amount' =>
                        $paymentAmount,
                    'payment_date' =>
                        $paymentDate,

                    /*
                     * |--------------------------------------------------------------------------
                     * | Actions
                     * |--------------------------------------------------------------------------
                     */
                    'actions' => [
                        'can_edit' => true,
                        'can_pay' => !$isPaymentSuccessful,
                        'can_download' =>
                            $isPaymentSuccessful,
                        'download_url' => $isPaymentSuccessful
                            ? url(
                                '/api/admission/online-form/'
                                . rawurlencode($application->form_id)
                                . '/download?nar_id='
                                . $narId
                            )
                            : null,
                    ],
                ];
            }
        );

        /*
         * |--------------------------------------------------------------------------
         * | Dashboard Response
         * |--------------------------------------------------------------------------
         */

        return response()->json([
            'success' => true,
            'data' => [
                /*
                 * |--------------------------------------------------------------------------
                 * | Counts
                 * |--------------------------------------------------------------------------
                 */
                'forms_count' =>
                    $formsCount,
                'enquiries_count' =>
                    $enquiriesCount,

                /*
                 * |--------------------------------------------------------------------------
                 * | Total Amount Paid
                 * |--------------------------------------------------------------------------
                 */
                'amount_paid' =>
                    $totalAmountPaid,

                /*
                 * |--------------------------------------------------------------------------
                 * | Applications
                 * |--------------------------------------------------------------------------
                 */
                'applications' =>
                    $applications,
            ],
        ]);
    }

    public function checkExistingUser(Request $request)
    {
        /*
         * |--------------------------------------------------------------------------
         * | Prepare Request (Same Flexible Input Style As sendOtp)
         * |--------------------------------------------------------------------------
         */

        $requestData = $request->all();

        if (empty($requestData['type'])) {
            if (!empty($requestData['email'])) {
                $requestData['type'] = 'email';

                $requestData['value'] =
                    $requestData['email'];
            } elseif (!empty($requestData['mobile'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['mobile'];
            } elseif (!empty($requestData['phone_no'])) {
                $requestData['type'] = 'mobile';

                $requestData['value'] =
                    $requestData['phone_no'];
            }
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['email'])
        ) {
            $requestData['value'] =
                $requestData['email'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['mobile'])
        ) {
            $requestData['value'] =
                $requestData['mobile'];
        }

        if (
            empty($requestData['value']) &&
            !empty($requestData['phone_no'])
        ) {
            $requestData['value'] =
                $requestData['phone_no'];
        }

        $request->replace($requestData);

        /*
         * |--------------------------------------------------------------------------
         * | Validate Request
         * |--------------------------------------------------------------------------
         */

        $validated = $request->validate([
            'type' =>
                'required|in:mobile,email',
            'value' =>
                'required|string',
        ]);

        $type =
            $validated['type'];

        $value =
            trim($validated['value']);

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Mobile
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $value =
                $this->normalizeMobileNumber(
                    $value
                );
        }

        /*
         * |--------------------------------------------------------------------------
         * | Look Up Existing Registration
         * |--------------------------------------------------------------------------
         */

        if ($type === 'mobile') {
            $registration =
                Admission::where(
                    'phone_no',
                    $value
                )->first();
        } else {
            $registration =
                Admission::where(
                    'email',
                    $value
                )->first();
        }

        /*
         * |--------------------------------------------------------------------------
         * | Response
         * |--------------------------------------------------------------------------
         */

        if (!$registration) {
            return response()->json([
                'success' => true,
                'data' => [
                    'exists' => false,
                    'parent_name' => null,
                    'nar_id' => null,
                ],
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'exists' => true,
                'parent_name' =>
                    $registration->parent_name,
                'nar_id' =>
                    $registration->nar_id,
            ],
        ]);
    }

    public function getClassesSectionsOfActiveAcademicYr(Request $request)
    {
        try {
            // 1. Get active academic year
            $academicYear = DB::table('settings')
                ->where('active', 'Y')
                ->value('academic_yr');

            if (!$academicYear) {
                return response()->json([
                    'success' => false,
                    'message' => 'Active academic year not found.',
                    'data' => [],
                ], 404);
            }

            // 2. Get classes with sections
            $classes = DB::table('class as c')
                ->leftJoin('section as s', function ($join) use ($academicYear) {
                    $join
                        ->on('c.class_id', '=', 's.class_id')
                        ->where('s.academic_yr', '=', $academicYear);
                })
                ->where('c.academic_yr', $academicYear)
                ->select(
                    'c.class_id',
                    'c.name as class_name',
                    's.section_id',
                    's.name as section_name',
                    'c.academic_yr'
                )
                ->orderBy('c.class_id')
                ->orderBy('s.section_id')
                ->get()
                ->groupBy('class_id')
                ->map(function ($rows) {
                    $class = $rows->first();

                    return [
                        'class_id' => $class->class_id,
                        'class_name' => $class->class_name,
                        'sections' => $rows
                            ->filter(fn($row) => $row->section_id !== null)
                            ->map(fn($row) => [
                                'section_id' => $row->section_id,
                                'section_name' => $row->section_name,
                            ])
                            ->values(),
                    ];
                })
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Classes and sections fetched successfully.',
                'academic_year' => $academicYear,
                'data' => $classes,
            ]);
        } catch (\Throwable $e) {
            \Log::error('Get Classes And Sections Error', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Unable to fetch classes and sections.',
            ], 500);
        }
    }

    public function getStudentsAccordingClassSection(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'class_id' => 'required|integer',
            'section_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        try {
            $students = DB::table('student')
                ->where('class_id', $request->input('class_id'))
                ->where('section_id', $request->input('section_id'))
                ->where('parent_id', '!=', 0)
                ->where('isDelete', '!=', 'Y')
                ->select(
                    'student_id',
                    'parent_id',
                    'class_id',
                    'section_id',
                    'first_name',
                    'mid_name',
                    'last_name',
                    'roll_no',
                    'reg_no'
                )
                ->selectRaw("
                CONCAT_WS(
                    ' ',
                    NULLIF(TRIM(first_name), ''),
                    NULLIF(TRIM(mid_name), ''),
                    NULLIF(TRIM(last_name), '')
                ) AS student_name
            ")
                ->orderBy('roll_no')
                ->orderBy('first_name')
                ->get();

            return response()->json([
                'success' => true,
                'message' => $students->isEmpty()
                    ? 'No students found.'
                    : 'Students fetched successfully.',
                'count' => $students->count(),
                'data' => $students,
            ], 200);
        } catch (\Tymon\JWTAuth\Exceptions\JWTException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid, expired, or missing authentication token.',
            ], 401);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch students.',
            ], 500);
        }
    }

    public function getStudentParentInformation(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'class_id' => 'required|integer',
            'section_id' => 'required|integer',
            'student_name' => 'required|string|max:300',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        // Normalize extra spaces and letter case.
        $studentName = mb_strtolower(
            preg_replace('/\s+/u', ' ', trim($validated['student_name'])),
            'UTF-8'
        );

        try {
            $students = DB::table('student')
                ->where('class_id', $validated['class_id'])
                ->where('section_id', $validated['section_id'])
                ->where('isDelete', '!=', 'Y')
                ->select(
                    'student_id',
                    'parent_id',
                    'class_id',
                    'section_id',
                    'first_name',
                    'mid_name',
                    'last_name'
                )
                ->get();

            $matches = $students->filter(function ($student) use ($studentName) {
                $fullName = collect([
                    $student->first_name,
                    $student->mid_name,
                    $student->last_name,
                ])
                    ->filter(fn($part) => trim((string) $part) !== '')
                    ->implode(' ');

                $fullName = mb_strtolower(
                    preg_replace('/\s+/u', ' ', trim($fullName)),
                    'UTF-8'
                );

                return $studentName !== '' && $fullName === $studentName;
            })->values();

            if ($matches->isEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This student does not exist in the selected class and section.',
                ], 404);
            }

            // Do not return the wrong parent's information for duplicate names.
            if ($matches->count() > 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Multiple students have this name in the selected class and section. Please enter full name.',
                ], 409);
            }

            $student = $matches->first();

            if (empty($student->parent_id)) {
                return response()->json([
                    'success' => false,
                    'message' => 'No parent is linked to this student.',
                ], 404);
            }

            $parent = DB::table('parent')
                ->where('parent_id', $student->parent_id)
                ->first();

            if (!$parent) {
                return response()->json([
                    'success' => false,
                    'message' => 'Parent information was not found for this student.',
                ], 404);
            }

            // Return contact information only, not passwords or other private fields.
            // Adjust these column names if your parent table uses different names.
            $parentData = (array) $parent;

            return response()->json([
                'success' => true,
                'message' => 'Student and parent information fetched successfully.',
                'data' => [
                    'student' => $student,
                    'parent' => $parentData,
                ],
            ], 200);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch student parent information.',
            ], 500);
        }
    }

    public function getSchoolInformation(Request $request)
    {
        $schoolCode = $request->attributes->get('school_code');

        if (!in_array($schoolCode, ['SACS', 'HSCS', 'JPS', 'STCS'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or missing school code.',
            ], 400);
        }

        try {
            $settings = DB::table('settings')
                ->where('active', 'Y')
                ->first();

            if (!$settings) {
                return response()->json([
                    'success' => false,
                    'message' => 'School settings not found.',
                ], 404);
            }

            $schoolName = trim((string) ($settings->institute_name ?? ''));

            if ($schoolName === '') {
                $schoolName = trim((string) ($settings->institute_name ?? ''));
            }

            $schoolLogo = null;

            // Check common logo filenames inside the selected school's folder.
            foreach (['logo.png', 'logo.jpg', 'logo.jpeg', 'logo.jpg.jpeg'] as $filename) {
                $relativePath = "images/school/{$schoolCode}/{$filename}";

                if (is_file(public_path($relativePath))) {
                    $schoolLogo = asset($relativePath);
                    break;
                }
            }

            return response()->json([
                'success' => true,
                'message' => 'School information fetched successfully.',
                'data' => [
                    'school_code' => $schoolCode,
                    'school_name' => $schoolName,
                    'school_logo' => $schoolLogo,
                ],
            ], 200);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch school information.',
            ], 500);
        }
    }
}
