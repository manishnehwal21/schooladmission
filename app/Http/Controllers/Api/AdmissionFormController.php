<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AdmissionDocumentType;
use App\Models\AdmissionForm;
use App\Models\AdmissionUploadDocument;
use App\Models\OnlineAdmissionForm;
use App\Services\AdmissionDocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdmissionFormController extends Controller
{
    public function __construct(private readonly AdmissionDocumentStorage $documentStorage) {}

    /**
     * ============================================================
     * Get Admission Form Details
     * ============================================================
     *
     * GET:
     * /api/admission/form/{formId}?academic_yr=2026-2027
     *
     * This API returns:
     *
     * - Admission form information
     * - Form configuration
     * - Required documents
     * - Optional documents
     * - Uploaded status of each document
     * - Document URL when uploaded
     */
    public function getFormDetails(Request $request, $formId)
    {
        $academicYear = $request->query('academic_yr');

        if (!$academicYear) {
            return response()->json([
                'success' => false,
                'message' => 'academic_yr is required.'
            ], 422);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find Admission Form
         * |--------------------------------------------------------------------------
         */

        $form = AdmissionForm::where('form_id', $formId)
            ->where('academic_yr', $academicYear)
            ->where('is_active', 'Y')
            ->first();

        if (!$form) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Admission form not found for this form ID and academic year.'
            ], 404);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Get Active Document Types
         * |--------------------------------------------------------------------------
         * |
         * | Documents are loaded dynamically from:
         * |
         * | admission_document_types
         * |
         */

        $documentTypes = AdmissionDocumentType::where('is_active', 'Y')
            ->orderBy('id')
            ->get();

        /*
         * |--------------------------------------------------------------------------
         * | Get Uploaded Documents
         * |--------------------------------------------------------------------------
         */

        $uploadedDocuments = AdmissionUploadDocument::where(
            'form_id',
            $formId
        )->get();

        /*
         * |--------------------------------------------------------------------------
         * | Create Uploaded Document Lookup
         * |--------------------------------------------------------------------------
         */

        $uploadedDocumentsByCode = $uploadedDocuments->keyBy(function ($document) {
            return strtoupper(trim($document->doc_type));
        });

        /*
         * |--------------------------------------------------------------------------
         * | Build Document List
         * |--------------------------------------------------------------------------
         */

        $school = (string) $request->attributes->get('school_code');
        $documents = $documentTypes->map(function ($documentType) use (
            $uploadedDocumentsByCode, $school
        ) {
            $code = strtoupper(trim($documentType->code));

            $uploadedDocument = $uploadedDocumentsByCode->get($code);

            $uploaded = $uploadedDocument !== null;
            $located = $uploadedDocument ? $this->documentStorage->locate($uploadedDocument, $school) : null;

            return [
                'id' => $documentType->id,
                'code' => $documentType->code,
                'name' => $documentType->name,
                'is_required' => $documentType->is_required,
                'is_active' => $documentType->is_active,
                // Important for frontend
                'uploaded' => $uploaded,
                'image_name' => $uploadedDocument
                    ? $uploadedDocument->image_name
                    : null,
                'document_url' => $uploadedDocument
                    ? ($located['url'] ?? asset(
                        'storage/admission_documents/'
                        . $uploadedDocument->image_name
                    ))
                    : null,
            ];
        })->values();

        /*
         * |--------------------------------------------------------------------------
         * | Required Documents
         * |--------------------------------------------------------------------------
         */

        $requiredDocuments = $documents
            ->where('is_required', 'Y')
            ->values();

        /*
         * |--------------------------------------------------------------------------
         * | Optional Documents
         * |--------------------------------------------------------------------------
         */

        $optionalDocuments = $documents
            ->where('is_required', 'N')
            ->values();

        /*
         * |--------------------------------------------------------------------------
         * | Missing Required Documents
         * |--------------------------------------------------------------------------
         */

        $missingRequiredDocuments = $requiredDocuments
            ->where('uploaded', false)
            ->values();

        /*
         * |--------------------------------------------------------------------------
         * | Check Required Documents
         * |--------------------------------------------------------------------------
         */

        $allRequiredDocumentsUploaded =
            $missingRequiredDocuments->isEmpty();

        /*
         * |--------------------------------------------------------------------------
         * | Final Response
         * |--------------------------------------------------------------------------
         */

        return response()->json([
            'success' => true,
            'data' => [
                /*
                 * |--------------------------------------------------------------------------
                 * | Admission Form Details
                 * |--------------------------------------------------------------------------
                 */
                'form_id' => $form->form_id,
                'class_id' => $form->class_id,
                'academic_yr' => $form->academic_yr,
                'form_title' => $form->form_title,
                'form_description' => $form->form_description,

                /*
                 * |--------------------------------------------------------------------------
                 * | Form Configuration
                 * |--------------------------------------------------------------------------
                 */
                'form_configuration' => [
                    'student_details' =>
                        $form->student_details_enabled === 'Y',
                    'address_details' =>
                        $form->address_details_enabled === 'Y',
                    'additional_details' =>
                        $form->additional_details_enabled === 'Y',
                ],

                /*
                 * |--------------------------------------------------------------------------
                 * | DOCUMENT TYPES
                 * |--------------------------------------------------------------------------
                 * |
                 * | This is the important fix.
                 * |
                 * | The frontend can use document_types directly.
                 * |
                 */
                'document_types' => $documents,

                /*
                 * |--------------------------------------------------------------------------
                 * | All Documents
                 * |--------------------------------------------------------------------------
                 */
                'documents' => $documents,

                /*
                 * |--------------------------------------------------------------------------
                 * | Required Documents
                 * |--------------------------------------------------------------------------
                 */
                'required_documents' => $requiredDocuments,

                /*
                 * |--------------------------------------------------------------------------
                 * | Optional Documents
                 * |--------------------------------------------------------------------------
                 */
                'optional_documents' => $optionalDocuments,

                /*
                 * |--------------------------------------------------------------------------
                 * | Missing Required Documents
                 * |--------------------------------------------------------------------------
                 */
                'missing_required_documents' =>
                    $missingRequiredDocuments,

                /*
                 * |--------------------------------------------------------------------------
                 * | Required Document Completion
                 * |--------------------------------------------------------------------------
                 */
                'all_required_documents_uploaded' =>
                    $allRequiredDocumentsUploaded,
            ]
        ]);
    }

    /**
     * ============================================================
     * Save Student Details
     * ============================================================
     *
     * POST:
     * /api/admission/student-details
     *
     * form_id is generated automatically.
     */
    // public function saveStudentDetails(Request $request)
    // {
    //     $fieldAliases = [
    //         'classId' => 'class_id',
    //         'academicYear' => 'academic_yr',
    //         'narId' => 'nar_id',
    //         'firstName' => 'first_name',
    //         'middleName' => 'mid_name',
    //         'middle_name' => 'mid_name',
    //         'lastName' => 'last_name',
    //         'dateOfBirth' => 'dob',
    //         'date_of_birth' => 'dob',
    //         'birthPlace' => 'birth_place',
    //         'mother_tongue' => 'mother_tongue',
    //         'motherTongue' => 'mother_tongue',
    //         'siblingClassId' => 'sibling_class_id',
    //         'siblingStudentId' => 'sibling_student_id',
    //         'smsSendingPhoneNo' => 'sms_sending_phone_no',
    //         'permAddress' => 'perm_address',
    //     ];
    //     foreach ($fieldAliases as $alias => $field) {
    //         if (!$request->has($field) && $request->has($alias)) {
    //             $request->merge([
    //                 $field => $request->input($alias)
    //             ]);
    //         }
    //     }
    //     /*
    //     |--------------------------------------------------------------------------
    //     | Validation
    //     |--------------------------------------------------------------------------
    //     */
    //     $validated = $request->validate([
    //         'class_id' => 'required|integer',
    //         'nar_id' => 'required|integer',
    //         'first_name' => 'required|string|max:100',
    //         'mid_name' => 'nullable|string|max:100',
    //         'last_name' => 'nullable|string|max:100',
    //         'dob' => 'required|date',
    //         'birth_place' => 'required|string|max:50',
    //         'gender' => 'required|string|max:20',
    //         'religion' => 'nullable|string|max:100',
    //         'caste' => 'nullable|string|max:100',
    //         'subcaste' => 'nullable|string|max:100',
    //         'nationality' => 'nullable|string|max:100',
    //         'mother_tongue' => 'required|string|max:20',
    //         'category' => 'required|string|max:8',
    //         'locality' => 'nullable|string|max:50',
    //         'city' => 'nullable|string|max:30',
    //         'state' => 'nullable|string|max:30',
    //         'pincode' => 'nullable|integer',
    //         'perm_address' => 'nullable|string|max:100',
    //         'sibling' => 'nullable|string|max:20',
    //         'sibling_class_id' => 'nullable|string|max:10',
    //         'sibling_student_id' => 'nullable|string|max:100',
    //         'sms_sending_phone_no' => 'nullable|string|max:10',
    //         'other_area' => 'nullable|string|max:50',
    //     ]);
    //     $genderCodes = [
    //         'male' => 'M',
    //         'female' => 'F',
    //         'other' => 'O',
    //     ];
    //     $siblingCodes = [
    //         'yes' => 'Y',
    //         'no' => 'N',
    //     ];
    //     $gender = strtolower(trim($validated['gender']));
    //     $sibling = strtolower(
    //         trim($validated['sibling'] ?? '')
    //     );
    //     $validated['gender'] =
    //         $genderCodes[$gender]
    //         ?? strtoupper(substr($gender, 0, 1));
    //     $validated['sibling'] =
    //         $siblingCodes[$sibling]
    //         ?? (
    //             $sibling !== ''
    //                 ? strtoupper(substr($sibling, 0, 1))
    //                 : 'N'
    //         );
    //     try {
    //         DB::beginTransaction();
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Find Selected Class
    //         |--------------------------------------------------------------------------
    //         */
    //         $class = DB::table('class')
    //             ->where('class_id', $validated['class_id'])
    //             ->first();
    //         if (!$class) {
    //             DB::rollBack();
    //             return response()->json([
    //                 'success' => false,
    //                 'message' => 'Selected class not found.'
    //             ], 404);
    //         }
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Find Active Admission Form
    //         |--------------------------------------------------------------------------
    //         */
    //         $admissionForm = AdmissionForm::where(
    //             'class_id',
    //             $validated['class_id']
    //         )
    //             ->where('is_active', 'Y')
    //             ->orderByDesc('academic_yr')
    //             ->first();
    //         if (!$admissionForm) {
    //             DB::rollBack();
    //             return response()->json([
    //                 'success' => false,
    //                 'message' =>
    //                     'No active admission form found for the selected class and academic year.'
    //             ], 404);
    //         }
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Academic Year
    //         |--------------------------------------------------------------------------
    //         */
    //         $academicYear = $admissionForm->academic_yr;
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Prepare Short Academic Year
    //         |--------------------------------------------------------------------------
    //         */
    //         $shortAcademicYear = $academicYear;
    //         if (
    //             preg_match(
    //                 '/^(\d{4})-(\d{4})$/',
    //                 $academicYear,
    //                 $matches
    //             )
    //         ) {
    //             $shortAcademicYear =
    //                 $matches[1] .
    //                 '-' .
    //                 substr($matches[2], -2);
    //         }
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Get Class Name
    //         |--------------------------------------------------------------------------
    //         */
    //         $className = $class->name;
    //         $className = strtoupper(
    //             trim($className)
    //         );
    //         $className = preg_replace(
    //             '/[^A-Z0-9]+/',
    //             '-',
    //             $className
    //         );
    //         $className = trim(
    //             $className,
    //             '-'
    //         );
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Generate Form ID
    //         |--------------------------------------------------------------------------
    //         */
    //         $shortClassName = Str::upper(Str::substr(trim($className), 0, 3));
    //         $prefix =
    //             $shortAcademicYear .
    //             '-' .
    //             $shortClassName;
    //         $lastStudent = OnlineAdmissionForm::where(
    //             'form_id',
    //             'like',
    //             $prefix . '-%'
    //         )
    //             ->orderByDesc('adm_form_pk')
    //             ->first();
    //         $nextNumber = 1;
    //         if (
    //             $lastStudent &&
    //             $lastStudent->form_id
    //         ) {
    //             $parts = explode(
    //                 '-',
    //                 $lastStudent->form_id
    //             );
    //             $lastNumber = end($parts);
    //             if (is_numeric($lastNumber)) {
    //                 $nextNumber =
    //                     ((int) $lastNumber) + 1;
    //             }
    //         }
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Four Digit Sequence
    //         |--------------------------------------------------------------------------
    //         */
    //         $uniqueFormId =
    //             $prefix .
    //             '-' .
    //             str_pad(
    //                 $nextNumber,
    //                 4,
    //                 '0',
    //                 STR_PAD_LEFT
    //             );
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Safety Check
    //         |--------------------------------------------------------------------------
    //         */
    //         while (
    //             OnlineAdmissionForm::where(
    //                 'form_id',
    //                 $uniqueFormId
    //             )->exists()
    //         ) {
    //             $nextNumber++;
    //             $uniqueFormId =
    //                 $prefix .
    //                 '-' .
    //                 str_pad(
    //                     $nextNumber,
    //                     4,
    //                     '0',
    //                     STR_PAD_LEFT
    //                 );
    //         }
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Prepare Student Data
    //         |--------------------------------------------------------------------------
    //         */
    //         $data = [
    //             'form_id' =>
    //                 $uniqueFormId,
    //             'academic_yr' =>
    //                 $academicYear,
    //             'class_id' =>
    //                 $validated['class_id'],
    //             'first_name' =>
    //                 strtoupper(
    //                     trim($validated['first_name'])
    //                 ),
    //             'mid_name' =>
    //                 isset($validated['mid_name'])
    //                     ? strtoupper(
    //                         trim($validated['mid_name'])
    //                     )
    //                     : '',
    //             'last_name' =>
    //                 isset($validated['last_name'])
    //                     ? strtoupper(
    //                         trim($validated['last_name'])
    //                     )
    //                     : '',
    //             'dob' =>
    //                 $validated['dob'],
    //             'birth_place' =>
    //                 strtoupper(
    //                     trim($validated['birth_place'])
    //                 ),
    //             'gender' =>
    //                 strtoupper(
    //                     trim($validated['gender'])
    //                 ),
    //             'religion' =>
    //                 isset($validated['religion'])
    //                     ? strtoupper(
    //                         trim($validated['religion'])
    //                     )
    //                     : '',
    //             'caste' =>
    //                 isset($validated['caste'])
    //                     ? strtoupper(
    //                         trim($validated['caste'])
    //                     )
    //                     : null,
    //             'subcaste' =>
    //                 isset($validated['subcaste'])
    //                     ? strtoupper(
    //                         trim($validated['subcaste'])
    //                     )
    //                     : null,
    //             'nationality' =>
    //                 isset($validated['nationality'])
    //                     ? strtoupper(
    //                         trim($validated['nationality'])
    //                     )
    //                     : null,
    //             'mother_tongue' =>
    //                 strtoupper(
    //                     trim($validated['mother_tongue'])
    //                 ),
    //             'category' =>
    //                 strtoupper(
    //                     trim($validated['category'])
    //                 ),
    //             'locality' =>
    //                 isset($validated['locality'])
    //                     ? strtoupper(
    //                         trim($validated['locality'])
    //                     )
    //                     : '',
    //             'city' =>
    //                 isset($validated['city'])
    //                     ? strtoupper(
    //                         trim($validated['city'])
    //                     )
    //                     : '',
    //             'state' =>
    //                 isset($validated['state'])
    //                     ? strtoupper(
    //                         trim($validated['state'])
    //                     )
    //                     : '',
    //             'pincode' =>
    //                 $validated['pincode'] ?? 0,
    //             'perm_address' =>
    //                 isset($validated['perm_address'])
    //                     ? strtoupper(
    //                         trim($validated['perm_address'])
    //                     )
    //                     : '',
    //             'sibling' =>
    //                 isset($validated['sibling'])
    //                     ? strtoupper(
    //                         trim($validated['sibling'])
    //                     )
    //                     : 'N',
    //             'sibling_class_id' =>
    //                 $validated['sibling_class_id'] ?? null,
    //             'sibling_student_id' =>
    //                 $validated['sibling_student_id'] ?? null,
    //             'nar_id' =>
    //                 $validated['nar_id'],
    //             'student_id' =>
    //                 0,
    //             'other_area' =>
    //                 isset($validated['other_area'])
    //                     ? strtoupper(
    //                         trim($validated['other_area'])
    //                     )
    //                     : '',
    //             'sms_sending_phone_no' =>
    //                 $validated['sms_sending_phone_no'] ?? '',
    //             'application_date' =>
    //                 now()->toDateString(),
    //             'admission_form_status' =>
    //                 'Applied',
    //         ];
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Save Student Admission Form
    //         |--------------------------------------------------------------------------
    //         */
    //         $student =
    //             OnlineAdmissionForm::create($data);
    //         DB::commit();
    //         /*
    //         |--------------------------------------------------------------------------
    //         | Success Response
    //         |--------------------------------------------------------------------------
    //         */
    //         return response()->json([
    //             'success' => true,
    //             'message' =>
    //                 'Student admission form submitted successfully.',
    //             'data' => [
    //                 'form_id' =>
    //                     $student->form_id,
    //                 'nar_id' =>
    //                     $student->nar_id,
    //                 'academic_yr' =>
    //                     $student->academic_yr,
    //                 'class_id' =>
    //                     $student->class_id,
    //                 'class_name' =>
    //                     $class->name,
    //                 'adm_form_pk' =>
    //                     $student->adm_form_pk,
    //                 'first_name' =>
    //                     $student->first_name,
    //                 'mid_name' =>
    //                     $student->mid_name,
    //                 'last_name' =>
    //                     $student->last_name,
    //                 'dob' =>
    //                     $student->dob,
    //                 'birth_place' =>
    //                     $student->birth_place,
    //                 'gender' =>
    //                     $student->gender,
    //                 'religion' =>
    //                     $student->religion,
    //                 'caste' =>
    //                     $student->caste,
    //                 'subcaste' =>
    //                     $student->subcaste,
    //                 'nationality' =>
    //                     $student->nationality,
    //                 'mother_tongue' =>
    //                     $student->mother_tongue,
    //                 'category' =>
    //                     $student->category,
    //                 'locality' =>
    //                     $student->locality,
    //                 'city' =>
    //                     $student->city,
    //                 'state' =>
    //                     $student->state,
    //                 'pincode' =>
    //                     $student->pincode,
    //                 'perm_address' =>
    //                     $student->perm_address,
    //                 'sibling' =>
    //                     $student->sibling,
    //                 'sibling_class_id' =>
    //                     $student->sibling_class_id,
    //                 'sibling_student_id' =>
    //                     $student->sibling_student_id,
    //                 'admission_form_status' =>
    //                     $student->admission_form_status,
    //             ]
    //         ], 201);
    //     } catch (\Exception $e) {
    //         DB::rollBack();
    //         return response()->json([
    //             'success' => false,
    //             'message' =>
    //                 'Failed to save student details.',
    //             'error' =>
    //                 $e->getMessage()
    //         ], 500);
    //     }
    // }
    public function saveStudentDetails(Request $request)
    {
        /*
         * |--------------------------------------------------------------------------
         * | Frontend field aliases
         * |--------------------------------------------------------------------------
         */

        $aliases = [
            'formId' => 'form_id',
            'narId' => 'nar_id',
            'classId' => 'class_id',
            'academicYear' => 'academic_yr',
            'firstName' => 'first_name',
            'middleName' => 'mid_name',
            'middle_name' => 'mid_name',
            'lastName' => 'last_name',
            'dateOfBirth' => 'dob',
            'date_of_birth' => 'dob',
            'birthPlace' => 'birth_place',
            'motherTongue' => 'mother_tongue',
            'permAddress' => 'perm_address',
            'otherArea' => 'other_area',
            'siblingClassId' => 'sibling_class_id',
            'siblingStudentId' => 'sibling_student_id',
            'smsSendingPhoneNo' => 'sms_sending_phone_no',
            'fatherName' => 'father_name',
            'fatherMobile' => 'f_mobile',
            'fatherEmail' => 'father_email',
            'fatherOccupation' => 'father_occupation',
            'motherName' => 'mother_name',
            'motherMobile' => 'm_mobile',
            'motherEmail' => 'mother_email',
            'motherOccupation' => 'mother_occupation',
            'guardianName' => 'guardian_name',
            'guardianMobile' => 'guardian_mobile',
            'guardianRelation' => 'guardian_relation',
            'previousSchool' => 'previous_school',
            'previousClass' => 'previous_class',
            'previousPercentage' => 'previous_percentage',
            'previousBoard' => 'previous_board',
            'bloodGroup' => 'blood_group',
            'identificationMark' => 'identification_mark',
            'medicalInformation' => 'medical_information',
            'additionalRemarks' => 'additional_remarks',
        ];

        foreach ($aliases as $alias => $field) {
            if (
                !$request->exists($field) &&
                $request->exists($alias)
            ) {
                $request->merge([
                    $field => $request->input($alias)
                ]);
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Create or update mode
         * |--------------------------------------------------------------------------
         */

        $formId = trim((string) $request->input('form_id', ''));
        $isUpdate = $formId !== '';

        /*
         * |--------------------------------------------------------------------------
         * | Validation
         * |--------------------------------------------------------------------------
         */

        $rules = [
            'form_id' => 'nullable|string|max:100',
            'nar_id' => 'required|integer',
            'class_id' => [
                Rule::requiredIf(!$isUpdate),
                'sometimes',
                'integer',
            ],
            'academic_yr' => 'sometimes|nullable|string|max:20',
            // Student Details
            'first_name' => [
                Rule::requiredIf(!$isUpdate),
                'sometimes',
                'string',
                'max:100',
            ],
            'mid_name' => 'sometimes|nullable|string|max:100',
            'last_name' => 'sometimes|nullable|string|max:100',
            'dob' => 'sometimes|nullable|date',
            'birth_place' => 'sometimes|nullable|string|max:50',
            'gender' => 'sometimes|nullable|string|max:20',
            'religion' => 'sometimes|nullable|string|max:100',
            'caste' => 'sometimes|nullable|string|max:100',
            'subcaste' => 'sometimes|nullable|string|max:100',
            'nationality' => 'sometimes|nullable|string|max:100',
            'mother_tongue' => 'sometimes|nullable|string|max:20',
            'category' => 'sometimes|nullable|string|max:8',
            // Address
            'locality' => 'sometimes|nullable|string|max:50',
            'city' => 'sometimes|nullable|string|max:30',
            'state' => 'sometimes|nullable|string|max:30',
            'pincode' => 'sometimes|nullable|digits:6',
            'perm_address' => 'sometimes|nullable|string|max:100',
            'other_area' => 'sometimes|nullable|string|max:50',
            // Parents
            'father_name' => 'sometimes|nullable|string|max:100',
            'father_mobile' => 'sometimes|nullable|digits:10',
            'father_email' => 'sometimes|nullable|email|max:150',
            'father_occupation' => 'sometimes|nullable|string|max:100',
            'mother_name' => 'sometimes|nullable|string|max:100',
            'mother_mobile' => 'sometimes|nullable|digits:10',
            'mother_email' => 'sometimes|nullable|email|max:150',
            'mother_occupation' => 'sometimes|nullable|string|max:100',
            'guardian_name' => 'sometimes|nullable|string|max:100',
            'guardian_mobile' => 'sometimes|nullable|digits:10',
            'guardian_relation' => 'sometimes|nullable|string|max:50',
            // Siblings
            'sibling' => 'sometimes|nullable|string|max:20',
            'sibling_class_id' => 'sometimes|nullable|string|max:10',
            'sibling_student_id' => 'sometimes|nullable|string|max:100',
            // Academic
            'previous_school' => 'sometimes|nullable|string|max:150',
            'previous_class' => 'sometimes|nullable|string|max:50',
            'previous_percentage' => 'sometimes|nullable|numeric|between:0,100',
            'previous_board' => 'sometimes|nullable|string|max:100',
            // Additional Information
            'blood_group' => 'sometimes|nullable|string|max:10',
            'identification_mark' => 'sometimes|nullable|string|max:255',
            'medical_information' => 'sometimes|nullable|string|max:1000',
            'additional_remarks' => 'sometimes|nullable|string|max:1000',
            'sms_sending_phone_no' => 'sometimes|nullable|digits:10',
            'stud_aadhar' => 'sometimes|nullable|digits:12',
            // Father
            'father_qualification' => 'sometimes|nullable|string|max:150',
            'father_aadhaar' => 'sometimes|nullable|digits:12',
            'father_designation' => 'sometimes|nullable|string|max:150',
            'father_nature_of_business' => 'sometimes|nullable|string|max:150',
            'father_office_address' => 'sometimes|nullable|string|max:255',
            // Mother
            'mother_qualification' => 'sometimes|nullable|string|max:150',
            'mother_aadhaar' => 'sometimes|nullable|digits:12',
            'mother_designation' => 'sometimes|nullable|string|max:150',
            'mother_nature_of_business' => 'sometimes|nullable|string|max:150',
            'mother_office_address' => 'sometimes|nullable|string|max:255',
            // Parent preferences
            'area_in_which_parent_can_contribute' => 'sometimes|nullable|string|max:255',
            'acheivements' => 'sometimes|nullable|string|max:100',
            'type' => 'sometimes|nullable|string|max:10',
            'account_id' => 'sometimes|nullable|max:1',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();

        /*
         * |--------------------------------------------------------------------------
         * | Normalize values
         * |--------------------------------------------------------------------------
         */

        foreach ($validated as $key => $value) {
            if (!is_string($value)) {
                continue;
            }

            $value = trim($value);

            if ($key === 'gender' && $value !== '') {
                $validated[$key] = match (strtolower($value)) {
                    'male', 'm' => 'M',
                    'female', 'f' => 'F',
                    'other', 'o' => 'O',
                    default => strtoupper($value),
                };
            } elseif ($key === 'sibling' && $value !== '') {
                $validated[$key] = match (strtolower($value)) {
                    'yes', 'y' => 'Y',
                    'no', 'n' => 'N',
                    default => strtoupper($value),
                };
            } elseif (str_ends_with($key, '_email')) {
                $validated[$key] = strtolower($value);
            } elseif (!in_array($key, [
                'form_id',
                'academic_yr',
                'dob',
                'pincode',
                'sms_sending_phone_no',
                'father_mobile',
                'mother_mobile',
                'guardian_mobile',
            ])) {
                $validated[$key] = strtoupper($value);
            } else {
                $validated[$key] = $value;
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Only persist known application columns
         * |--------------------------------------------------------------------------
         */

        $payload = collect($validated)
            ->except(['form_id', 'nar_id', 'academic_yr'])
            ->all();

        // Frontend field => Actual database column
        $fieldMapping = [
            // Student
            'stud_aadhar' => 'stud_aadhar',
            // Father
            'father_mobile' => 'f_mobile',
            'father_email' => 'f_email',
            'father_qualification' => 'f_qualification',
            'father_aadhaar' => 'f_aadhar_no',
            'father_designation' => 'f_designation',
            'father_nature_of_business' => 'f_nature_of_bussiness',
            'father_office_address' => 'f_office_add',
            // Mother
            'mother_mobile' => 'm_mobile',
            'mother_email' => 'm_emailid',
            'mother_qualification' => 'm_qualification',
            'mother_aadhaar' => 'm_aadhar_no',
            'mother_designation' => 'm_designation',
            'mother_nature_of_business' => 'm_nature_of_bussiness',
            'mother_office_address' => 'm_office_add',
        ];
        if (array_key_exists('acheivements', $validated)) {
            $payload['acheivements'] = $validated['acheivements'];
        }
        foreach ($fieldMapping as $frontendField => $databaseField) {
            if (
                $frontendField !== $databaseField &&
                array_key_exists($frontendField, $payload)
            ) {
                $payload[$databaseField] = $payload[$frontendField];
                unset($payload[$frontendField]);
            }
        }

        try {
            return DB::transaction(function () use (
                $isUpdate,
                $formId,
                $validated,
                $payload
            ) {
                /*
                 * |--------------------------------------------------------------------------
                 * | UPDATE EXISTING FORM
                 * |--------------------------------------------------------------------------
                 */

                if ($isUpdate) {
                    $student = OnlineAdmissionForm::where(
                        'form_id',
                        $formId
                    )
                        ->where('nar_id', $validated['nar_id'])
                        ->lockForUpdate()
                        ->first();

                    if (!$student) {
                        return response()->json([
                            'success' => false,
                            'message' =>
                                'Admission form not found for the provided form_id and nar_id.',
                        ], 404);
                    }

                    // Do not allow changing class after form creation.
                    if (
                        isset($payload['class_id']) &&
                        (int) $payload['class_id'] !== (int) $student->class_id
                    ) {
                        return response()->json([
                            'success' => false,
                            'message' =>
                                'class_id cannot be changed after form creation.',
                        ], 422);
                    }

                    unset($payload['class_id']);

                    $student->fill($payload);
                    $student->save();

                    return response()->json([
                        'success' => true,
                        'message' =>
                            'Student admission form updated successfully.',
                        'action' => 'updated',
                        'form_id' => $student->form_id,
                        'nar_id' => $student->nar_id,
                        'data' => $student->fresh(),
                    ], 200);
                }

                /*
                 * |--------------------------------------------------------------------------
                 * | CREATE NEW FORM
                 * |--------------------------------------------------------------------------
                 */

                $class = DB::table('class')
                    ->where('class_id', $validated['class_id'])
                    ->first();

                if (!$class) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Selected class not found.',
                    ], 404);
                }

                $admissionForm = AdmissionForm::where(
                    'class_id',
                    $validated['class_id']
                )
                    ->where('is_active', 'Y')
                    ->orderByDesc('academic_yr')
                    ->first();

                if (!$admissionForm) {
                    return response()->json([
                        'success' => false,
                        'message' =>
                            'No active admission form found for the selected class.',
                    ], 404);
                }

                $academicYear = $admissionForm->academic_yr;

                /*
                 * |--------------------------------------------------------------------------
                 * | Form ID prefix
                 * |--------------------------------------------------------------------------
                 */

                $shortAcademicYear = $academicYear;

                if (preg_match(
                    '/^(\d{4})-(\d{4})$/',
                    $academicYear,
                    $matches
                )) {
                    $shortAcademicYear =
                        $matches[1] . '-' . substr($matches[2], -2);
                }

                $className = strtoupper(trim($class->name));

                $className = preg_replace(
                    '/[^A-Z0-9]+/',
                    '-',
                    $className
                );

                $shortClassName = Str::substr(
                    trim($className, '-'),
                    0,
                    3
                );

                $admissionShift = strtolower(trim((string) ($validated['type'] ?? '')));

                $prefix = $shortAcademicYear . '-' . $shortClassName;
                $prefix .= match ($admissionShift) {
                    'shift 1' => '-MOR',
                    'shift 2' => '-AFT',
                    'any shift' => '-ANY',
                    default => '',
                };

                /*
                 * |--------------------------------------------------------------------------
                 * | Lock prefix sequence to prevent duplicate numbers
                 * |--------------------------------------------------------------------------
                 * |
                 * | MySQL / InnoDB:
                 * | This locks the class row for the duration of
                 * | form-number generation and creation.
                 * |--------------------------------------------------------------------------
                 */

                DB::table('class')
                    ->where('class_id', $validated['class_id'])
                    ->lockForUpdate()
                    ->first();

                $existingIds = OnlineAdmissionForm::where(
                    'form_id',
                    'like',
                    $prefix . '-%'
                )
                    ->pluck('form_id');

                $maxNumber = 0;

                foreach ($existingIds as $existingId) {
                    if (preg_match(
                        '/^' . preg_quote($prefix, '/') . '-(\d+)$/',
                        $existingId,
                        $match
                    )) {
                        $maxNumber = max(
                            $maxNumber,
                            (int) $match[1]
                        );
                    }
                }

                $nextNumber = $maxNumber + 1;

                $uniqueFormId = $prefix . '-' . str_pad(
                    $nextNumber,
                    4,
                    '0',
                    STR_PAD_LEFT
                );

                /*
                 * |--------------------------------------------------------------------------
                 * | Create record
                 * |--------------------------------------------------------------------------
                 */

                $payload['form_id'] = $uniqueFormId;
                $payload['nar_id'] = $validated['nar_id'];
                $payload['academic_yr'] = $academicYear;
                $payload['class_id'] = $validated['class_id'];
                $payload['student_id'] = 0;
                $payload['application_date'] = now()->toDateString();
                $payload['admission_form_status'] = 'Applied';

                $payload['sibling'] = $payload['sibling'] ?? 'N';

                $student = OnlineAdmissionForm::create($payload);

                return response()->json([
                    'success' => true,
                    'message' =>
                        'Student admission form created successfully.',
                    'action' => 'created',
                    'form_id' => $student->form_id,
                    'nar_id' => $student->nar_id,
                    'data' => $student->fresh(),
                ], 201);
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save student details.',
                'error' => config('app.debug')
                    ? $e->getMessage()
                    : null,
            ], 500);
        }
    }
}
