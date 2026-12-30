<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Admission;
use App\Models\Enquiry;
use App\Models\OnlineAdmissionForm;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdmissionEnquiryController extends Controller
{
    public function saveConversionReference(Request $request)
    {
        $data = $request->validate([
            'enquiry_number' => 'required|string|max:30',
            'form_id' => 'required|string|max:100',
        ]);

        return DB::transaction(function () use ($data) {
            $enquiry = Enquiry::where('enquiry_number', $data['enquiry_number'])
                ->lockForUpdate()
                ->first();

            if (!$enquiry) {
                return response()->json(['status' => false, 'message' => 'Enquiry not found.'], 404);
            }

            $form = OnlineAdmissionForm::where('form_id', $data['form_id'])
                ->whereNotNull('nar_id')
                ->where('nar_id', $enquiry->nar_id)
                ->first(['form_id']);

            if (!$form) {
                return response()->json(['status' => false, 'message' => 'Form not found for this registration.'], 404);
            }

            if (filled($enquiry->conversion_reference) && $enquiry->conversion_reference !== $form->form_id) {
                return response()->json(['status' => false, 'message' => 'Enquiry already linked to another form.'], 409);
            }

            if ($enquiry->conversion_reference !== $form->form_id) {
                $enquiry->conversion_reference = $form->form_id;
                $enquiry->save();
            }

            return response()->json([
                'status' => true,
                'data' => $enquiry->only(['enquiry_number', 'conversion_reference']),
            ]);
        });
    }

    /**
     * ============================================================
     * ACTIVE ACADEMIC YEAR (from settings table)
     * ============================================================
     *
     * Returns e.g. "2026-2027", or null if no active year is set.
     */
    private function activeAcademicYear(): ?string
    {
        $activeYear = DB::table('settings')
            ->where('active', 'Y')
            ->value('academic_yr');

        return $activeYear ? trim((string) $activeYear) : null;
    }

    /**
     * ============================================================
     * ACTIVE + UPCOMING ACADEMIC YEARS (from settings table)
     * ============================================================
     *
     * Active year   : settings.active = 'Y'
     * Upcoming years: settings.active = 'N' AND academic_yr > active year
     *                 (older years are also 'N', so they are excluded)
     *
     * Returns e.g. ['2026-2027', '2027-2028']
     */
    private function enquiryAcademicYears(): array
    {
        $active = $this->activeAcademicYear();

        if (!$active) {
            return [];
        }

        $upcoming = DB::table('settings')
            ->where('active', 'N')
            ->where('academic_yr', '>', $active)
            ->orderBy('academic_yr')
            ->pluck('academic_yr')
            ->map(fn($year) => trim((string) $year))
            ->all();

        return array_values(array_unique(array_merge([$active], $upcoming)));
    }

    /**
     * ============================================================
     * RESOLVE nar_id FROM WHATEVER KEY NAME THE FRONTEND SENT
     * ============================================================
     */
    private function resolveNarId(Request $request): void
    {
        if ($request->has('nar_id')) {
            return;
        }

        foreach ([
            'narId',
            'user_id',
            'userId',
            'parent_id',
            'parentId',
        ] as $alternateKey) {
            if ($request->has($alternateKey)) {
                $request->merge([
                    'nar_id' => $request->input($alternateKey)
                ]);

                return;
            }
        }
    }

    /**
     * ============================================================
     * GET ALL CLASSES (active + upcoming academic years)
     * ============================================================
     *
     * GET:
     * /api/admission/enquiry/classes
     *
     * Every class carries its academic_yr so the frontend can show
     * e.g. "Nursery (2027-2028)".
     */
    public function getClasses()
    {
        $academicYears = $this->enquiryAcademicYears();

        $classes = $academicYears
            ? DB::table('class')
                ->select(
                    'class_id',
                    'name',
                    'academic_yr'
                )
                ->whereIn('academic_yr', $academicYears)
                ->orderBy('academic_yr')
                ->orderBy('class_id')
                ->get()
            : collect();

        return response()->json([
            'success' => true,
            'data' => [
                'classes' => $classes
            ]
        ]);
    }

    /**
     * ============================================================
     * GET GENDER OPTIONS
     * ============================================================
     *
     * GET:
     * /api/admission/enquiry/genders
     */
    public function getGenders()
    {
        $genders = DB::table('admission_form_field_options')
            ->where('field_name', 'gender')
            ->where('is_active', 'Y')
            ->orderBy('display_order')
            ->get([
                'field_option_id',
                'option_value'
            ]);

        return response()->json([
            'success' => true,
            'data' => [
                'genders' => $genders
            ]
        ]);
    }

    /**
     * ============================================================
     * CREATE ADMISSION ENQUIRY
     * ============================================================
     *
     * POST:
     * /api/admission/enquiries
     */
    public function store(Request $request)
    {
        $aliases = [
            'nar_id' => ['narId', 'user_id', 'userId', 'parent_id', 'parentId'],
            'first_name' => ['firstName', 'student_first_name', 'studentFirstName'],
            'middle_name' => ['middleName', 'student_middle_name', 'studentMiddleName'],
            'last_name' => ['lastName', 'student_last_name', 'studentLastName'],
            'dob' => ['date_of_birth', 'dateOfBirth', 'birth_date'],
            'gender' => [
                'student_gender',
                'studentGender',
                'gender_id',
                'genderId',
                'gender_option_id',
            ],
            'class' => ['class_name', 'className'],
            'father_name' => ['fatherName'],
            'mother_name' => ['motherName'],
            'contact_no' => ['contactNo', 'phone_no', 'phone', 'mobile'],
            'email' => ['email_address', 'emailAddress'],
            'academic_yr' => ['academic_year', 'academicYear', 'academicYr'],
        ];

        $validated = $request->validate([
            // Keep all existing validation rules
            'class_id' => ['required', 'integer', 'min:1'],
            'class' => ['nullable', 'string', 'max:100'],
            'academic_yr' => ['nullable', 'string', 'max:20'],
            // Keep remaining validation rules
        ]);

        foreach ($aliases as $field => $alternateKeys) {
            if ($request->filled($field)) {
                continue;
            }

            foreach ($alternateKeys as $alternateKey) {
                if ($request->filled($alternateKey)) {
                    $request->merge([
                        $field => $request->input($alternateKey),
                    ]);
                    break;
                }
            }
        }

        if (!$request->filled('class') && $request->filled('class_id')) {
            $request->merge(['class' => $request->input('class_id')]);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Academic years allowed for enquiries
         * | (active year + upcoming years from the settings table)
         * |--------------------------------------------------------------------------
         */

        $academicYears = $this->enquiryAcademicYears();

        /*
         * Optional: frontend can send the academic year of the selected
         * class (the dropdown returns academic_yr for every class).
         * This tells apart the same class name in two different years.
         */
        $requestedYear = trim((string) $request->input('academic_yr'));

        /*
         * |--------------------------------------------------------------------------
         * | If a class_id was sent, convert it to the class name
         * | (class table, active + upcoming academic years)
         * |--------------------------------------------------------------------------
         */

        if ($request->filled('class') && is_numeric($request->input('class'))) {
            $class = DB::table('class')
                ->select('class_id', 'name', 'academic_yr')
                ->where('class_id', $validated['class_id'])
                ->first();

            if (!$class) {
                return response()->json([
                    'success' => false,
                    'message' => 'Selected class not found.',
                ], 422);
            }

            if (empty($class->academic_yr)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Academic year not found for selected class.',
                ], 422);
            }

            if ($class) {
                $request->merge(['class' => $class->name]);
            }
        }

        $this->resolveNarId($request);

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Gender
         * |--------------------------------------------------------------------------
         */

        $genderInput = trim((string) $request->input('gender'));

        if ($genderInput !== '' && ctype_digit($genderInput)) {
            $genderOption = DB::table('admission_form_field_options')
                ->where('field_name', 'gender')
                ->where('is_active', 'Y')
                ->where('field_option_id', (int) $genderInput)
                ->value('option_value');

            if ($genderOption !== null) {
                $genderInput = trim((string) $genderOption);
            }
        }

        $genderNormalized = strtolower($genderInput);
        $genderMap = [
            'male' => 'M',
            'm' => 'M',
            'female' => 'F',
            'f' => 'F',
            'other' => 'O',
            'others' => 'O',
            'o' => 'O',
        ];

        if (isset($genderMap[$genderNormalized])) {
            $request->merge(['gender' => $genderMap[$genderNormalized]]);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Class
         * |--------------------------------------------------------------------------
         */

        if ($request->has('class')) {
            $request->merge([
                'class' => trim(
                    (string) $request->input('class')
                )
            ]);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Normalize String Fields
         * |--------------------------------------------------------------------------
         */

        foreach ([
            'first_name',
            'middle_name',
            'last_name',
            'father_name',
            'mother_name',
            'contact_no',
            'current_school',
            'address',
            'pincode',
            'email',
            'question'
        ] as $field) {
            if ($request->has($field)) {
                $value = $request->input($field);

                $request->merge([
                    $field => is_string($value)
                        ? trim($value)
                        : $value
                ]);
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Normalize All Documents Available
         * |--------------------------------------------------------------------------
         * |
         * | Database:
         * |
         * | Y = Yes
         * | N = No
         * |
         */

        if ($request->has('all_documents_available')) {
            $documentsInput =
                $request->input('all_documents_available');

            if (
                $documentsInput === true ||
                $documentsInput === 1 ||
                $documentsInput === '1' ||
                strtolower((string) $documentsInput) === 'y' ||
                strtolower((string) $documentsInput) === 'yes' ||
                strtolower((string) $documentsInput) === 'true'
            ) {
                $request->merge([
                    'all_documents_available' => 'Y'
                ]);
            } elseif (
                $documentsInput === false ||
                $documentsInput === 0 ||
                $documentsInput === '0' ||
                strtolower((string) $documentsInput) === 'n' ||
                strtolower((string) $documentsInput) === 'no' ||
                strtolower((string) $documentsInput) === 'false'
            ) {
                $request->merge([
                    'all_documents_available' => 'N'
                ]);
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Normalize Sibling Checkbox
         * |--------------------------------------------------------------------------
         * |
         * | Frontend can send:
         * |
         * | true / false
         * | 1 / 0
         * | Y / N
         * | yes / no
         * |
         * | Database stores:
         * |
         * | Y / N
         * |
         */

        if ($request->has('sibling_currently_studying')) {
            $siblingInput =
                $request->input(
                    'sibling_currently_studying'
                );

            if (
                $siblingInput === true ||
                $siblingInput === 1 ||
                $siblingInput === '1' ||
                strtolower((string) $siblingInput) === 'y' ||
                strtolower((string) $siblingInput) === 'yes' ||
                strtolower((string) $siblingInput) === 'true'
            ) {
                $request->merge([
                    'sibling_currently_studying' => 'Y'
                ]);
            } elseif (
                $siblingInput === false ||
                $siblingInput === 0 ||
                $siblingInput === '0' ||
                strtolower((string) $siblingInput) === 'n' ||
                strtolower((string) $siblingInput) === 'no' ||
                strtolower((string) $siblingInput) === 'false'
            ) {
                $request->merge([
                    'sibling_currently_studying' => 'N'
                ]);
            }
        }

        /*
         * |--------------------------------------------------------------------------
         * | Validate Request
         * |--------------------------------------------------------------------------
         */

        $validated = $request->validate([
            /*
             * |--------------------------------------------------------------------------
             * | Parent / Registration
             * |--------------------------------------------------------------------------
             */
            'nar_id' => [
                'nullable',
                'integer'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Student Details
             * |--------------------------------------------------------------------------
             */
            'first_name' => [
                'required',
                'string',
                'max:100'
            ],
            'middle_name' => [
                'nullable',
                'string',
                'max:100'
            ],
            'last_name' => [
                'nullable',
                'string',
                'max:100'
            ],
            'dob' => [
                'required',
                'string'
            ],
            'gender' => [
                'required',
                'string',
                'in:M,F,O'
            ],

            /*
             * Frontend sends class name.
             */
            'class' => [
                'required',
                'string',
                'max:100'
            ],

            /*
             * Optional academic year of the selected class.
             */
            'academic_yr' => [
                'nullable',
                'string',
                'max:20'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Parent Details
             * |--------------------------------------------------------------------------
             */
            'father_name' => [
                'nullable',
                'string',
                'max:100'
            ],
            'mother_name' => [
                'nullable',
                'string',
                'max:100'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Contact Details
             * |--------------------------------------------------------------------------
             */
            'contact_no' => [
                'required',
                'string',
                'max:20'
            ],
            'email' => [
                'nullable',
                'email',
                'max:150'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | School Details
             * |--------------------------------------------------------------------------
             */
            'current_school' => [
                'nullable',
                'string',
                'max:200'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Address
             * |--------------------------------------------------------------------------
             */
            'address' => [
                'nullable',
                'string'
            ],
            'pincode' => [
                'nullable',
                'string',
                'max:10'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Sibling
             * |--------------------------------------------------------------------------
             */
            'sibling_currently_studying' => [
                'nullable',
                'string',
                'in:Y,N'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Documents
             * |--------------------------------------------------------------------------
             */
            'all_documents_available' => [
                'nullable',
                'string',
                'in:Y,N'
            ],

            /*
             * |--------------------------------------------------------------------------
             * | Question
             * |--------------------------------------------------------------------------
             */
            'question' => [
                'nullable',
                'string'
            ],
        ]);

        /*
         * |--------------------------------------------------------------------------
         * | Get Parent nar_id
         * |--------------------------------------------------------------------------
         */

        $narId = $validated['nar_id'] ?? null;

        /*
         * |--------------------------------------------------------------------------
         * | At Least One Parent Name Required
         * |--------------------------------------------------------------------------
         */

        if (
            empty($validated['father_name']) &&
            empty($validated['mother_name'])
        ) {
            return response()->json([
                'success' => false,
                'message' =>
                    'At least one parent name is required.'
            ], 422);
        }

        if (!$narId) {
            $email = trim((string) ($validated['email'] ?? ''));
            $contactNumber = preg_replace('/\D+/', '', $validated['contact_no']);
            $registration = $email !== ''
                ? Admission::where('email', $email)->first()
                : null;

            if (!$registration) {
                $phoneCandidates = [$contactNumber];
                if (strlen($contactNumber) === 10) {
                    $phoneCandidates[] = '91' . $contactNumber;
                    $phoneCandidates[] = '+91' . $contactNumber;
                }

                $registration = Admission::whereIn('phone_no', $phoneCandidates)->first();
            }

            if (!$registration) {
                $registration = Admission::create([
                    'parent_name' => $validated['father_name']
                        ?: $validated['mother_name'],
                    'email' => $email !== '' ? $email : null,
                    'phone_no' => $contactNumber,
                    'date' => now()->toDateString(),
                ]);
            }

            $narId = $registration->nar_id;
        }

        /*
         * |--------------------------------------------------------------------------
         * | Find Selected Class
         * | (class table, active + upcoming academic years from settings)
         * |--------------------------------------------------------------------------
         */

        $className =
            trim($validated['class']);

        /*
         * |--------------------------------------------------------------------------
         * | Convert Gender For Database
         * |--------------------------------------------------------------------------
         */

        $gender = $validated['gender'];

        /*
         * |--------------------------------------------------------------------------
         * | Convert Date Of Birth
         * |--------------------------------------------------------------------------
         */

        try {
            $dobValue = trim($validated['dob']);
            $dobFormat = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dobValue)
                ? 'Y-m-d'
                : 'm/d/Y';
            $parsedDob = Carbon::createFromFormat($dobFormat, $dobValue);

            if (!$parsedDob) {
                throw new \InvalidArgumentException('Invalid date of birth.');
            }

            $dob = $parsedDob->format('Y-m-d');
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Invalid date of birth. Please use MM/DD/YYYY format.'
            ], 422);
        }

        /*
         * |--------------------------------------------------------------------------
         * | Documents Value
         * |--------------------------------------------------------------------------
         */

        $documentsAvailable =
            $validated['all_documents_available'] ?? 'N';

        /*
         * |--------------------------------------------------------------------------
         * | Sibling Value
         * |--------------------------------------------------------------------------
         */

        $siblingCurrentlyStudying =
            $validated['sibling_currently_studying'] ?? 'N';

        /*
         * |--------------------------------------------------------------------------
         * | Generate Enquiry Number
         * |--------------------------------------------------------------------------
         */

        $year =
            now()->format('Y');

        $lastEnquiry =
            Enquiry::where(
                'enquiry_number',
                'like',
                'ENQ-' . $year . '-%'
            )
                ->orderByDesc('id')
                ->first();

        if ($lastEnquiry) {
            $lastNumber =
                (int) substr(
                    $lastEnquiry->enquiry_number,
                    strrpos(
                        $lastEnquiry->enquiry_number,
                        '-'
                    ) + 1
                );

            $nextNumber =
                $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }

        $enquiryNumber =
            'ENQ-'
            . $year
            . '-'
            . str_pad(
                $nextNumber,
                4,
                '0',
                STR_PAD_LEFT
            );

        /*
         * |--------------------------------------------------------------------------
         * | Save Enquiry
         * |--------------------------------------------------------------------------
         */

        $enquiry =
            Enquiry::create([
                'nar_id' =>
                    $narId,
                'enquiry_number' =>
                    $enquiryNumber,

                /*
                 * | Every new enquiry starts as: new
                 */
                'status' =>
                    'new',

                /*
                 * | Student Details
                 */
                'first_name' =>
                    trim(
                        $validated['first_name']
                    ),
                'middle_name' =>
                    !empty($validated['middle_name'])
                        ? trim($validated['middle_name'])
                        : null,
                'last_name' =>
                    !empty($validated['last_name'])
                        ? trim($validated['last_name'])
                        : null,
                'dob' =>
                    $dob,
                'gender' =>
                    $gender,

                /*
                 * | Class
                 */
                'class' =>
                    $class->name,

                /*
                 * | Academic year of the selected class
                 */
                'academic_yr' =>
                    $class->academic_yr,

                /*
                 * | Parent Details
                 */
                'father_name' =>
                    !empty($validated['father_name'])
                        ? trim($validated['father_name'])
                        : null,
                'mother_name' =>
                    !empty($validated['mother_name'])
                        ? trim($validated['mother_name'])
                        : null,

                /*
                 * | Contact Details
                 */
                'contact_no' =>
                    trim(
                        $validated['contact_no']
                    ),
                'email' =>
                    $validated['email'] ?? null,

                /*
                 * | School Details
                 */
                'current_school' =>
                    isset($validated['current_school'])
                        ? trim($validated['current_school'])
                        : null,

                /*
                 * | Address
                 */
                'address' =>
                    isset($validated['address'])
                        ? trim($validated['address'])
                        : null,
                'pincode' =>
                    isset($validated['pincode'])
                        ? trim($validated['pincode'])
                        : null,

                /*
                 * | Sibling
                 */
                'sibling_currently_studying' =>
                    $siblingCurrentlyStudying,

                /*
                 * | Documents
                 */
                'all_documents_available' =>
                    $documentsAvailable,

                /*
                 * | Question
                 */
                'question' =>
                    $validated['question'] ?? null,
            ]);

        /*
         * |--------------------------------------------------------------------------
         * | Success Response
         * |--------------------------------------------------------------------------
         */

        return response()->json([
            'success' =>
                true,
            'message' =>
                'Admission enquiry submitted successfully.',
            'data' => [
                'id' =>
                    $enquiry->id,
                'enquiry_number' =>
                    $enquiry->enquiry_number,
                'status' =>
                    $enquiry->status,

                /*
                 * | Student
                 */
                'first_name' =>
                    $enquiry->first_name,
                'middle_name' =>
                    $enquiry->middle_name,
                'last_name' =>
                    $enquiry->last_name,
                'dob' =>
                    $enquiry->dob,
                'gender' =>
                    $validated['gender'],
                'class' =>
                    $enquiry->class,
                'academic_yr' =>
                    $enquiry->academic_yr,

                /*
                 * | Parent
                 */
                'father_name' =>
                    $enquiry->father_name,
                'mother_name' =>
                    $enquiry->mother_name,

                /*
                 * | Contact
                 */
                'contact_no' =>
                    $enquiry->contact_no,
                'email' =>
                    $enquiry->email,

                /*
                 * | School
                 */
                'current_school' =>
                    $enquiry->current_school,

                /*
                 * | Address
                 */
                'address' =>
                    $enquiry->address,
                'pincode' =>
                    $enquiry->pincode,

                /*
                 * | Sibling
                 */
                'sibling_currently_studying' =>
                    $enquiry->sibling_currently_studying,

                /*
                 * | Documents
                 */
                'all_documents_available' =>
                    $enquiry->all_documents_available,

                /*
                 * | Question
                 */
                'question' =>
                    $enquiry->question,
                'created_at' =>
                    $enquiry->created_at,
            ]
        ], 201);
    }

    /**
     * ============================================================
     * GET ALL ADMISSION ENQUIRIES - PARENT
     * ============================================================
     *
     * GET:
     * /api/admission/enquiries?nar_id=2856
     *
     * Only enquiries belonging to that nar_id are returned.
     */
    public function index(Request $request)
    {
        $this->resolveNarId($request);

        $validated = $request->validate([
            'nar_id' => [
                'required',
                'integer'
            ]
        ]);

        $narId = $validated['nar_id'];

        // Resolve older enquiries without duplicating rows for ambiguous class names.
        $classes = DB::table('class')
            ->select('name', 'academic_yr')
            ->selectRaw('MIN(class_id) AS class_id')
            ->groupBy('name', 'academic_yr')
            ->havingRaw('COUNT(DISTINCT class_id) = 1');

        $enquiries = Enquiry::query()
            ->leftJoinSub($classes, 'c', function ($join) {
                $join
                    ->on('c.name', '=', 'enquiries.class')
                    ->on('c.academic_yr', '=', 'enquiries.academic_yr');
            })
            ->select('enquiries.*', 'c.class_id as matched_class_id')
            ->where('enquiries.nar_id', $narId)
            ->orderByDesc('enquiries.id')
            ->get();

        $genderMap = [
            'M' => 'Male',
            'F' => 'Female',
            'O' => 'Other',
        ];

        $enquiries->transform(
            function ($enquiry) use ($genderMap) {
                return [
                    'id' =>
                        $enquiry->id,
                    'enquiry_number' =>
                        $enquiry->enquiry_number,
                    'status' =>
                        $enquiry->status,

                    /*
                     * | Student
                     */
                    'first_name' =>
                        $enquiry->first_name,
                    'middle_name' =>
                        $enquiry->middle_name,
                    'last_name' =>
                        $enquiry->last_name,
                    'dob' =>
                        $enquiry->dob,
                    'gender' =>
                        $genderMap[
                            $enquiry->gender
                        ] ?? $enquiry->gender,
                    'class_id' => $enquiry->matched_class_id ?? $enquiry->class_id,
                    'class' =>
                        $enquiry->class,
                    'academic_yr' =>
                        $enquiry->academic_yr,

                    /*
                     * | Parent
                     */
                    'father_name' =>
                        $enquiry->father_name,
                    'mother_name' =>
                        $enquiry->mother_name,

                    /*
                     * | Contact
                     */
                    'contact_no' =>
                        $enquiry->contact_no,
                    'email' =>
                        $enquiry->email,

                    /*
                     * | School
                     */
                    'current_school' =>
                        $enquiry->current_school,

                    /*
                     * | Address
                     */
                    'address' =>
                        $enquiry->address,
                    'pincode' =>
                        $enquiry->pincode,

                    /*
                     * | Sibling
                     */
                    'sibling_currently_studying' =>
                        $enquiry->sibling_currently_studying,

                    /*
                     * | Documents
                     */
                    'all_documents_available' =>
                        $enquiry->all_documents_available,

                    /*
                     * | Question
                     */
                    'question' =>
                        $enquiry->question,
                    'form_id' => $enquiry->conversion_reference,
                    'created_at' =>
                        $enquiry->created_at,
                    'updated_at' =>
                        $enquiry->updated_at,
                ];
            }
        );

        return response()->json([
            'success' =>
                true,
            'data' => [
                'enquiries' =>
                    $enquiries,
            ]
        ]);
    }

    /**
     * ============================================================
     * GET SINGLE ADMISSION ENQUIRY - PARENT
     * ============================================================
     *
     * GET:
     * /api/admission/enquiries/{id}?nar_id=2856
     *
     * Parent can only access their own enquiry.
     */
    public function show(Request $request, $id)
    {
        $this->resolveNarId($request);

        $validated = $request->validate([
            'nar_id' => [
                'required',
                'integer'
            ]
        ]);

        $narId = $validated['nar_id'];

        $enquiry = Enquiry::where(
            'id',
            $id
        )
            ->where(
                'nar_id',
                $narId
            )
            ->first();

        if (!$enquiry) {
            return response()->json([
                'success' =>
                    false,
                'message' =>
                    'Admission enquiry not found.'
            ], 404);
        }

        $genderMap = [
            'M' => 'Male',
            'F' => 'Female',
            'O' => 'Other',
        ];

        return response()->json([
            'success' =>
                true,
            'data' => [
                'id' =>
                    $enquiry->id,
                'enquiry_number' =>
                    $enquiry->enquiry_number,
                'status' =>
                    $enquiry->status,

                /*
                 * | Student
                 */
                'first_name' =>
                    $enquiry->first_name,
                'middle_name' =>
                    $enquiry->middle_name,
                'last_name' =>
                    $enquiry->last_name,
                'dob' =>
                    $enquiry->dob,
                'gender' =>
                    $genderMap[
                        $enquiry->gender
                    ] ?? $enquiry->gender,
                'class' =>
                    $enquiry->class,
                'academic_yr' =>
                    $enquiry->academic_yr,

                /*
                 * | Parent
                 */
                'father_name' =>
                    $enquiry->father_name,
                'mother_name' =>
                    $enquiry->mother_name,

                /*
                 * | Contact
                 */
                'contact_no' =>
                    $enquiry->contact_no,
                'email' =>
                    $enquiry->email,

                /*
                 * | School
                 */
                'current_school' =>
                    $enquiry->current_school,

                /*
                 * | Address
                 */
                'address' =>
                    $enquiry->address,
                'pincode' =>
                    $enquiry->pincode,

                /*
                 * | Sibling
                 */
                'sibling_currently_studying' =>
                    $enquiry->sibling_currently_studying,

                /*
                 * | Documents
                 */
                'all_documents_available' =>
                    $enquiry->all_documents_available,

                /*
                 * | Question
                 */
                'question' =>
                    $enquiry->question,
                'created_at' =>
                    $enquiry->created_at,
                'updated_at' =>
                    $enquiry->updated_at,
            ]
        ]);
    }
}
