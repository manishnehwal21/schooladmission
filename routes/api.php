<?php

use App\Http\Controllers\Api\AdminEnquiryController;
use App\Http\Controllers\Api\AdmissionController;
use App\Http\Controllers\Api\AdmissionDocumentController;
use App\Http\Controllers\Api\AdmissionDocumentTypeController;
use App\Http\Controllers\Api\AdmissionEnquiryController;
use App\Http\Controllers\Api\AdmissionFormController;
use App\Http\Controllers\Api\AdmissionFormFieldOptionController;
use App\Http\Controllers\Api\AdmissionInstructionAdminController;
use App\Http\Controllers\Api\AdmissionInstructionController;
use App\Http\Controllers\Api\AdmissionPaymentController;
use App\Http\Controllers\Api\AdmissionSignatureController;
use App\Http\Controllers\Api\EasebuzzController;
use App\Http\Controllers\Api\OnlineAdmissionFormController;
use Illuminate\Support\Facades\Route;

Route::middleware([
    \App\Http\Middleware\SetSchoolDatabase::class
])->group(function () {
    Route::get('/admission/registration/check-user', [AdmissionController::class, 'checkExistingUser']);
    Route::get('/admission/registration/{narId}', [AdmissionController::class, 'getRegistrationDetails']);
    Route::post('/admission/registration', [AdmissionController::class, 'createRegistration']);
    Route::post('/admission/send-otp', [AdmissionController::class, 'sendOtp']);
    Route::post('/admission/verify-otp', [AdmissionController::class, 'verifyOtp']);
    Route::post('/admission/resend-otp', [AdmissionController::class, 'resendOtp']);
    Route::get('/admission/classes', [AdmissionController::class, 'getClasses']);
    Route::get('/admission/class-types', [AdmissionController::class, 'getClassTypes']);
    Route::get('/admission/classes/for-user', [AdmissionController::class, 'getClassesForUser']);
    Route::get('/admission/form-fee', [AdmissionController::class, 'getFormFee']);
    Route::get('/admission/dashboard', [AdmissionController::class, 'getDashboard']);
    Route::post(
        '/admission/admin/instructions',
        [AdmissionInstructionAdminController::class, 'store']
    );
    Route::get(
        '/admission/instructions/{classId}',
        [AdmissionInstructionController::class, 'getInstructions']
    );
    Route::get(
        '/admission/form/{formId}',
        [AdmissionFormController::class, 'getFormDetails']
    );
    Route::get(
        '/admission/form-field-options',
        [AdmissionFormFieldOptionController::class, 'getOptions']
    );
    Route::post(
        '/admission/student-details',
        [AdmissionFormController::class, 'saveStudentDetails']
    );

    Route::get(
        '/admission/online-forms',
        [OnlineAdmissionFormController::class, 'index']
    );

    Route::get(
        '/admission/online-form/{formId}',
        [OnlineAdmissionFormController::class, 'show']
    );

    Route::get(
        '/admission/online-form/{formId}/download',
        [OnlineAdmissionFormController::class, 'download']
    );

    Route::put(
        '/admission/online-form/{formId}',
        [OnlineAdmissionFormController::class, 'update']
    );

    Route::delete(
        '/admission/online-form/{formId}',
        [OnlineAdmissionFormController::class, 'destroy']
    );
    // Admission Document APIs

    // Upload document
    Route::post(
        '/admission/online-form/{formId}/documents',
        [AdmissionDocumentController::class, 'upload']
    );

    // Get all documents
    Route::get(
        '/admission/online-form/{formId}/documents',
        [AdmissionDocumentController::class, 'index']
    );

    // View document information / URL
    Route::get(
        '/admission/online-form/{formId}/documents/{docType}',
        [AdmissionDocumentController::class, 'view']
    );

    // Delete document
    Route::delete(
        '/admission/online-form/{formId}/documents/{docType}',
        [AdmissionDocumentController::class, 'destroy']
    );
    Route::post(
        '/admission/payment/create',
        [AdmissionPaymentController::class, 'createPayment']
    );
    Route::get(
        '/admission/payment/{orderId}',
        [AdmissionPaymentController::class, 'paymentStatus']
    );

    Route::get(
        '/admission/document-types',
        [AdmissionDocumentTypeController::class, 'index']
    );
    // Admission Enquiry APIs
    Route::put('/admission/enquiries/conversion-reference', [AdmissionEnquiryController::class, 'saveConversionReference']);
    Route::post(
        '/admission/enquiries',
        [AdmissionEnquiryController::class, 'store']
    );

    Route::get(
        '/admission/enquiries',
        [AdmissionEnquiryController::class, 'index']
    );

    Route::get(
        '/admission/enquiries/{id}',
        [AdmissionEnquiryController::class, 'show']
    );
    Route::get(
        '/admission/enquiry/classes',
        [AdmissionEnquiryController::class, 'getClasses']
    );
    Route::get(
        '/admission/enquiry/genders',
        [AdmissionEnquiryController::class, 'getGenders']
    );
    Route::post(
        '/admission/signature',
        [AdmissionSignatureController::class, 'saveSignature']
    );

    Route::get(
        '/admission/signature/{formId}',
        [AdmissionSignatureController::class, 'getSignature']
    );

    Route::get('getclassessectionsofactiveacademicyr', [AdmissionController::class, 'getClassesSectionsOfActiveAcademicYr']);
    Route::get('get_students_according_class_section', [AdmissionController::class, 'getStudentsAccordingClassSection']);
    Route::get('get_student_parent_information', [AdmissionController::class, 'getStudentParentInformation']);
    Route::get('/get_school_information', [AdmissionController::class, 'getSchoolInformation']);

    // APIs for payment gateway integration
    Route::post('get_payment_gateway_name', [AdmissionPaymentController::class, 'getPaymentGateway']);
    Route::post('EB_online_payment_process', [EasebuzzController::class, 'initiate']);

    Route::prefix('admin/admission')->group(function () {
        // Get all enquiries
        Route::get('/enquiries', [AdminEnquiryController::class, 'index']);
        // Get one enquiry
        Route::get('/enquiries/{id}', [AdminEnquiryController::class, 'show']);
        // Update enquiry status
        Route::put('/enquiries/{id}/status', [AdminEnquiryController::class, 'updateStatus']);
    });
});
Route::post(
    '/admission/payment/easebuzz/callback/{school}/{account}/{order}',
    [EasebuzzController::class, 'callback']
)
    ->where(['school' => '[A-Z0-9]+', 'order' => '[A-Za-z0-9_-]{1,40}'])
    ->middleware('signed:relative')
    ->name('admission.payment.easebuzz.callback');
Route::post(
    '/admission/payment/callback/{school}/{account}/{order}',
    [AdmissionPaymentController::class, 'paymentCallback']
)
    ->whereAlphaNumeric('order')
    ->middleware('signed:relative')
    ->name('admission.payment.account-callback');

Route::post(
    '/admission/payment/callback',
    [AdmissionPaymentController::class, 'paymentCallback']
)->name('admission.payment.callback');

Route::get('/clear-all-caches', function () {
    try {
        $exitCode = Artisan::call('optimize:clear');

        if ($exitCode !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cache clearing did not complete successfully.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'All Laravel caches cleared successfully.',
        ], 200);
    } catch (\Throwable $e) {
        report($e);

        return response()->json([
            'success' => false,
            'message' => 'Failed to clear caches. Check Laravel logs.',
        ], 500);
    }
});
