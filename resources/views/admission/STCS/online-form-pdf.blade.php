<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admission Form - {{ $student->form_id ?? '' }}</title>
<style>
@page { size: A4 portrait; margin: 24px 32px 26px; }
* { box-sizing: border-box; }
body { font-family: DejaVu Serif, serif; font-size: 10px; color: #000; margin: 0; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
td { vertical-align: middle; }
.header td { vertical-align: middle; }
.school { text-align: center; font-size: 18px; font-weight: bold; }
.school-sub { text-align: center; font-size: 11px; margin-top: 5px; }
.logo { max-width: 78px; max-height: 80px; }
.student-photo { width: 85px; height: 96px; border: 1px solid #777; text-align: center; vertical-align: middle; }
.student-photo img { max-width: 83px; max-height: 94px; }
.small-placeholder { font-size: 8px; color: #555; }
.academic { text-align: center; font-size: 12px; font-weight: bold; margin-top: 10px; }
.form-number { margin-top: 10px; font-size: 11px; }
.section { text-align: center; font-size: 12px; font-weight: bold; margin: 15px 0 8px; text-transform: uppercase; }
.field-table td { padding: 6px 4px; font-size: 10px; }
.field-table .label { font-weight: bold; width: 19%; white-space: normal; }
.field-table .value { width: 31%; text-align: center; border-bottom: 1px dotted #000; overflow-wrap: anywhere; }
.address-table th { font-size: 10px; text-align: center; padding: 5px; }
.address-table td { width: 50%; text-align: center; vertical-align: top; padding: 8px 12px 5px; font-size: 10px; }
.address-value { min-height: 36px; border-bottom: 1px dotted #000; line-height: 1.5; }
.parent-table th { text-align: center; font-size: 11px; text-decoration: underline; padding: 5px; }
.parent-table td { padding: 6px 5px; font-size: 10px; }
.parent-table .parent-label { width: 29%; font-weight: bold; }
.parent-table .parent-value { width: 35.5%; text-align: center; border-bottom: 1px dotted #000; overflow-wrap: anywhere; }
.sibling td { padding: 6px; }
.page-break { page-break-before: always; }
.family-photo { margin: 8px auto 15px; width: 320px; height: 150px; border: 1px solid #555; text-align: center; }
.family-photo img { max-width: 316px; max-height: 146px; }
.body-copy { font-size: 10px; line-height: 1.55; text-align: justify; }
.body-copy p { margin: 5px 0 9px; }
.signature-table { margin-top: 34px; }
.signature-table td { width: 50%; padding: 0 22px; text-align: center; font-size: 10px; font-weight: bold; }
.signature-line { border-bottom: 1px dotted #000; height: 26px; margin-bottom: 6px; }
.date-row { margin: 17px 0 12px; font-size: 10px; }
.dotted { display: inline-block; border-bottom: 1px dotted #000; min-width: 115px; text-align: center; }
.docs-table td { width: 33.333%; padding: 6px 5px; vertical-align: top; font-size: 9px; }
.check { display: inline-block; width: 12px; height: 12px; border: 1px solid #000; margin-right: 4px; text-align: center; line-height: 11px; font-size: 9px; }
.check {
    font-family: "DejaVu Sans", sans-serif;
    font-size: 11px;
    line-height: 12px;
}
.office { margin-top: 18px; border: 1px solid #888; padding: 7px 10px 12px; }
.office-title { text-align: center; font-size: 11px; font-weight: bold; margin-bottom: 10px; }
.office td { font-size: 10px; padding: 8px 4px; }
.principal { text-align: right; margin-top: 24px; font-size: 10px; font-weight: bold; }
.principal span { display: inline-block; width: 180px; border-top: 1px dotted #000; padding-top: 5px; text-align: center; }
.student-photo {
    width: 85px;
    height: 96px;
    padding: 0;
    line-height: 0;
    overflow: hidden;
}

.student-photo img {
    display: block;
    width: 83px;
    height: 94px;
    max-width: none;
    max-height: none;
    margin: 0;
}

.family-photo {
    width: 320px;
    height: 150px;
    padding: 0;
    margin: 8px auto 15px;
    line-height: 0;
    overflow: hidden;
}

.family-photo img {
    display: block;
    width: 318px;
    height: 148px;
    max-width: none;
    max-height: none;
    margin: 0;
}

.small-placeholder {
    line-height: 1.4;
}
.statistics_line {
    text-transform: uppercase;
}
.footer { margin-top: 12px; font-size: 8px; text-align: right; }
</style>
</head>
<body>
@php
    $displayClass = $className ?? $student->class_name ?? $student->class_id ?? 'Nursery';
    $academicYear = $student->academic_yr ?? '';
    $formNumber = $student->form_id ?? '';
    $gender = match(strtoupper((string)($student->gender ?? ''))) {
        'M' => 'Male', 'F' => 'Female', 'O' => 'Other', default => $student->gender ?? ''
    };
    $presentAddress = collect([$student->locality ?? '', $student->city ?? '', $student->state ?? '', $student->pincode ?? ''])->filter(fn($v) => trim((string)$v) !== '')->implode(', ');
    $permanentAddress = $student->perm_address ?? '';
    $formatDate = function ($date) {
        if (empty($date)) return '';
        try { return \Carbon\Carbon::parse($date)->format('d-m-Y'); } catch (\Throwable $e) { return (string)$date; }
    };
    // The controller can pass $studentPhotoPath and $familyPhotoPath as local absolute paths.
    // Fallback fields are used only when they contain an existing local file path.
    $photoPath = $studentPhotoPath ?? $student->student_photo_path ?? null;
    $familyPath = $familyPhotoPath ?? $student->family_photo_path ?? null;
    $validPhoto = is_string($photoPath) && is_file($photoPath);
    $validFamily = is_string($familyPath) && is_file($familyPath);
    $logoPath = public_path('images/school/logo.jpg');
    if (!is_file($logoPath)) $logoPath = public_path('images/school/STCS/logo.webp');
    $uploadedTypes = collect($documents ?? [])
    ->filter(function ($doc) {
        return trim((string) data_get($doc, 'image_name', '')) !== '';
    })
    ->map(function ($doc) {
        return strtoupper(trim((string) data_get($doc, 'doc_type', '')));
    })
    ->unique()
    ->values()
    ->all();

    $hasDocument = function ($code) use ($uploadedTypes) {
        return in_array(
            strtoupper(trim((string) $code)),
            $uploadedTypes,
            true
        );
    };
@endphp

<!-- PAGE 1 -->
<table class="header">
<tr>
    <td style="width:19%; text-align:left;">
        @if(is_file($logoPath)) <img class="logo" src="{{ $logoPath }}" alt="School logo"> @endif
    </td>
    <td style="width:62%;">
        <div class="school">St. Teresa's Public School</div>
        <!--<div class="school-sub">(St. Arnold's Pre Primary, Pune)</div>-->
    </td>
    <td style="width:19%; text-align:right;">
        <table style="width:85px; margin-left:auto;"><tr><td class="student-photo">
            @if($validPhoto) <img src="{{ $photoPath }}" alt="Student photo">
            @else <span class="small-placeholder">STUDENT<br>PHOTO</span> @endif
        </td></tr></table>
    </td>
</tr>
</table>
<div class="academic">{{ $displayClass }} Academic Year ({{ $academicYear }})</div>
<div class="form-number">FORM No. &nbsp; <strong>{{ $formNumber }} @if(!empty($student->adm_form_pk)) ({{ $student->adm_form_pk }}) @endif</strong></div>

<div class="section">Student's Profile (Name as per Birth Certificate Only)</div>
<table class="field-table">
<tr><td class="label">First Name</td><td class="value">{{ $student->first_name ?? '' }}</td><td class="label">Middle Name</td><td class="value">{{ $student->mid_name ?? '' }}</td></tr>
<tr><td class="label">Surname</td><td class="value">{{ $student->last_name ?? '' }}</td><td class="label">Gender</td><td class="value">{{ $gender }}</td></tr>
<tr><td class="label">Date of Birth</td><td class="value">{{ $formatDate($student->dob ?? null) }}</td><td class="label">Aadhar UID</td><td class="value">{{ $student->stud_aadhar ?? '' }}</td></tr>
<tr><td class="label">Blood Group</td><td class="value">{{ $student->blood_group ?? '' }}</td><td class="label">Religion</td><td class="value">{{ $student->religion ?? '' }}</td></tr>
<tr><td class="label">Mother Tongue</td><td class="value">{{ $student->mother_tongue ?? '' }}</td><td class="label">Caste</td><td class="value">{{ $student->caste ?? '' }}</td></tr>
<tr><td class="label">Sub-Caste</td><td class="value">{{ $student->subcaste ?? '' }}</td><td class="label">Category</td><td class="value">{{ $student->category ?? '' }}</td></tr>
</table>

<div class="section">Parent's Address</div>
<table class="address-table">
<tr><th>PRESENT ADDRESS</th><th>PERMANENT ADDRESS</th></tr>
<tr><td><div class="address-value">{{ $presentAddress }}</div></td><td><div class="address-value">{{ $permanentAddress }}</div></td></tr>
</table>

<div class="section">Parent's Profile</div>
<table class="parent-table">
<tr><th style="width:29%; text-decoration:none;"></th><th style="width:35.5%;">FATHER</th><th style="width:35.5%;">MOTHER</th></tr>
<tr><td class="parent-label">NAME</td><td class="parent-value">{{ $student->father_name ?? '' }}</td><td class="parent-value">{{ $student->mother_name ?? '' }}</td></tr>
<tr><td class="parent-label">QUALIFICATION</td><td class="parent-value">{{ $student->f_qualification ?? '' }}</td><td class="parent-value">{{ $student->m_qualification ?? '' }}</td></tr>
<tr><td class="parent-label">AADHAR UID</td><td class="parent-value">{{ $student->f_aadhar_no ?? '' }}</td><td class="parent-value">{{ $student->m_aadhar_no ?? '' }}</td></tr>
<tr><td class="parent-label">OCCUPATION</td><td class="parent-value">{{ $student->father_occupation ?? '' }}</td><td class="parent-value">{{ $student->mother_occupation ?? '' }}</td></tr>
<tr><td class="parent-label">MOBILE NUMBER</td><td class="parent-value">{{ $student->f_mobile ?? '' }}</td><td class="parent-value">{{ $student->m_mobile ?? '' }}</td></tr>
<tr><td class="parent-label">EMAIL ID</td><td class="parent-value">{{ $student->f_email ?? '' }}</td><td class="parent-value">{{ $student->m_emailid ?? '' }}</td></tr>
</table>
@if(strtoupper((string)($student->sibling ?? 'N')) === 'Y')
<div class="section">SIBLING DETAILS</div>
    <table class="sibling">
        <tr>
            <td style="width:43%; font-weight:bold;">
                SIBLING STUDYING IN THIS SCHOOL:
            </td>
            <td style="border-bottom:1px dotted #000; text-align:center;">
                {{ $siblingDisplay ?? $student->sibling_student_id ?? '' }}

                @if(!empty($siblingClassSection))
                    ({{ $siblingClassSection }})
                @endif
            </td>
        </tr>
    </table>
@endif
<div class="footer">{{ $formNumber }} &nbsp; | &nbsp; Page 1 of 2</div>

<!-- PAGE 2 -->
<div class="page-break"></div>
<div class="family-photo">
    @if($validFamily) <img src="{{ $familyPath }}" alt="Family photo">
    @else <div class="small-placeholder" style="padding-top:60px;">FAMILY PHOTOGRAPH</div> @endif
</div>
<div class="section">Indemnity Bond</div>
<div class="body-copy">We shall not hold the school or authorities responsible for injuries or loss of life suffered in course of everyday activities.</div>
<div class="section">Declaration</div>
<div class="body-copy">
<p>I/we hereby certify that the above information provided by me/us is correct and I/we understand that if the information is found to be incorrect or false, the ward shall be automatically debarred from admission process/selection without any correspondence in this regard.</p>
<p>I/we understand that the registration/short listing does not guarantee admission to my/our ward. I/We accept the admission process undertaken by the school and the decision taken by the school authorities.</p>
<p>I/We hereby promise to abide by the decision of the school management, with regard to revision of fee. It may be to the extent of 10 to 15% every year as determined by the management. I/We understand this will be done in the interest of development of my/our child/children.</p>
</div>
<table class="signature-table"><tr>
<td><div class="signature-line"></div>FATHER'S SIGN.</td>
<td><div class="signature-line"></div>MOTHER'S SIGN.</td>
</tr></table>
<div class="date-row"><strong>DATE</strong> &nbsp; <span class="dotted">{{ $formatDate($student->application_date ?? null) }}</span></div>
<div class="section">Uploaded Documents (Kindly Tick)</div>
<div class="section">Uploaded Documents</div>

<table class="docs-table">
    @forelse($documentTypes->chunk(3) as $row)
        <tr>
            @foreach($row as $documentType)
                <td>
                    <span class="check">{{ $hasDocument($documentType->code) ? '✓' : '' }}</span>
                    {{ $documentType->name }}
                </td>
            @endforeach

            {{-- Complete the final row with empty cells --}}
            @for($i = $row->count(); $i < 3; $i++)
                <td></td>
            @endfor
        </tr>
    @empty
        <tr>
            <td colspan="3">No document types configured.</td>
        </tr>
    @endforelse
</table>
<div class="office">
<div class="office-title">FOR OFFICE USE</div>
<table><tr>
<td style="width:50%;"><span class="check"></span> ADMITTED</td>
<td style="width:50%;"><span class="check"></span> NOT ADMITTED</td>
</tr><tr>
<td>CLASS &nbsp; <span class="dotted"></span></td>
<td>W.E.F. &nbsp; <span class="dotted"></span></td>
</tr></table>
</div>
<div class="principal"><span>SIGNATURE OF THE PRINCIPAL</span></div>
<div class="footer">{{ $formNumber }} &nbsp; | &nbsp; Page 2 of 2</div>
</body>
</html>
