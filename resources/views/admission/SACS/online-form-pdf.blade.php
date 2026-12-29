<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Admission Form - {{ $student->form_id ?? '' }}</title>
<style>
@page { size: A4 portrait; margin: 24px 32px 26px; }
* { box-sizing: border-box; }
body { font-family: DejaVu Serif, serif; font-size: 12px; color: #000; margin: 0; }
.page-border {
    position: fixed;
    /* Offset the page margins so the color reaches the paper edge. */
    top: -24px;
    right: -32px;
    bottom: -26px;
    left: -32px;
}
.page-border.shift-one { border: 20px solid #0E49B5; }
.page-border.shift-two {
    /* Leave 18px (4.8mm) inside each paper edge for printer margins. */
    top: -6px;
    right: -14px;
    bottom: -8px;
    left: -14px;
    border: 7px solid #06065D;
}
.page-border.shift-two-inner {
    /* Keep a 4px white gap after the 7px navy border. */
    top: 5px;
    right: -3px;
    bottom: 3px;
    left: -3px;
    border: 7px solid #ED0101;
}
.page-border.any-shift {
    top: -18px;
    right: -26px;
    bottom: -20px;
    left: -26px;
    border: 6px solid #4E0911;
    border-radius: 18px;
}
.page-border.any-shift-inner {
    top: -9px;
    right: -17px;
    bottom: -11px;
    left: -17px;
    border: 3px solid #C9A6A9;
    border-radius: 12px;
}
.border-corner {
    position: fixed;
    width: 38px;
    height: 38px;
    border-top: 4px solid #4E0911;
    border-left: 4px solid #4E0911;
    border-top-left-radius: 12px;
}
.border-corner::before {
    content: '';
    position: absolute;
    top: 3px;
    left: 3px;
    width: 25px;
    height: 25px;
    border-top: 2px solid #4E0911;
    border-left: 2px solid #4E0911;
    border-top-left-radius: 9px;
}
.border-corner::after {
    content: '';
    position: absolute;
    top: 7px;
    left: 7px;
    width: 5px;
    height: 5px;
    background: #4E0911;
    transform: rotate(45deg);
}
.border-corner.top-left { top: -9px; left: -17px; }
.border-corner.top-right { top: -9px; right: -17px; transform: scaleX(-1); }
.border-corner.bottom-left { bottom: -11px; left: -17px; transform: scaleY(-1); }
.border-corner.bottom-right { bottom: -11px; right: -17px; transform: rotate(180deg); }
.border-medallion {
    position: fixed;
    left: 50%;
    margin-left: -25px;
    width: 50px;
    height: 12px;
    background: #fff;
}
.border-medallion.top { top: -14px; }
.border-medallion.bottom { bottom: -16px; }
.border-medallion span, .border-medallion::before, .border-medallion::after {
    position: absolute;
    transform: rotate(45deg);
}
.border-medallion span {
    top: 1px;
    left: 20px;
    width: 8px;
    height: 8px;
    border: 1px solid #4E0911;
    background: #C9A6A9;
}
.border-medallion::before, .border-medallion::after {
    content: '';
    top: 4px;
    width: 4px;
    height: 4px;
    background: #4E0911;
}
.border-medallion::before { left: 11px; }
.border-medallion::after { right: 11px; }
.border-floral {
    position: fixed;
    width: 16px;
    height: 34px;
    margin-top: -18px;
    border: 1px solid #4E0911;
    border-radius: 9px;
    background: #F9F1F2;
}
.border-floral.left { left: -20px; }
.border-floral.right { right: -20px; }
.border-floral.upper { top: 25%; }
.border-floral.middle { top: 50%; }
.border-floral.lower { top: 75%; }
.border-floral::before, .border-floral::after,
.border-floral-leaves::before, .border-floral-leaves::after {
    content: '';
    position: absolute;
}
.border-floral::before {
    top: 5px;
    left: 7.5px;
    width: 1px;
    height: 24px;
    background: #4E0911;
}
.border-floral::after {
    top: 15px;
    left: 6px;
    width: 4px;
    height: 4px;
    background: #4E0911;
    transform: rotate(45deg);
}
.border-floral-leaves {
    position: absolute;
    top: 9px;
    left: 0;
    width: 16px;
    height: 7px;
}
.border-floral-leaves.lower-leaves { top: 18px; transform: scaleY(-1); }
.border-floral-leaves::before, .border-floral-leaves::after {
    top: 0;
    width: 6px;
    height: 6px;
    background: #4E0911;
}
.border-floral-leaves::before { left: 2px; border-radius: 0 75% 0 75%; }
.border-floral-leaves::after { right: 2px; border-radius: 75% 0 75% 0; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
td { vertical-align: middle; }
.header td { vertical-align: middle; }
.school { text-align: center; font-size: 20px; font-weight: bold; }
.school-sub { text-align: center; font-size: 13px; margin-top: 5px; }
.logo { max-width: 78px; max-height: 80px; }
.student-photo { width: 85px; height: 96px; border: 1px solid #777; text-align: center; vertical-align: middle; }
.student-photo img { max-width: 83px; max-height: 94px; }
.small-placeholder { font-size: 10px; color: #555; }
.academic { text-align: center; font-size: 14px; font-weight: bold; margin-top: 10px; }
.form-number { margin-top: 10px; font-size: 13px; }
.section { text-align: center; font-size: 14px; font-weight: bold; margin: 15px 0 8px; text-transform: uppercase; }
.section-spaced { margin-top: 27px; }
.field-table td { padding: 6px 4px; }
.field-table .label { font-weight: bold; width: 19%; white-space: normal; }
.field-table .value { width: 31%; text-align: center; border-bottom: 1px dotted #000; overflow-wrap: anywhere; }
.address-table th { text-align: center; padding: 5px; }
.address-table td { width: 50%; text-align: center; vertical-align: top; padding: 8px 12px 5px; }
.address-value { min-height: 36px; border-bottom: 1px dotted #000; line-height: 1.5; }
.parent-table th { text-align: center; font-size: 13px; text-decoration: underline; padding: 5px; }
.parent-table td { padding: 6px 5px; }
.parent-table .parent-label { width: 29%; font-weight: bold; }
.parent-table .parent-value { width: 35.5%; text-align: center; border-bottom: 1px dotted #000; overflow-wrap: anywhere; }
.sibling td { padding: 6px; }
.page-break { page-break-before: always; }
.page-break ~ .section { margin: 9px 0 5px; }
.family-photo { margin: 8px auto 15px; width: 320px; height: 150px; border: 1px solid #555; text-align: center; }
.family-photo img { max-width: 316px; max-height: 146px; }
.body-copy { line-height: 1.35; text-align: justify; }
.body-copy p { margin: 4px 0 6px; }
.signature-table { margin-top: 24px; }
.signature-table td { width: 50%; padding: 0 22px; text-align: center; font-weight: bold; }
.signature-line { border-bottom: 1px dotted #000; height: 26px; margin-bottom: 6px; }
.date-row { margin: 12px 0 8px; }
.dotted { display: inline-block; border-bottom: 1px dotted #000; min-width: 115px; text-align: center; }
.docs-table td { width: 33.333%; padding: 3px 5px; vertical-align: top; font-size: 11px; }
.check { display: inline-block; width: 12px; height: 12px; border: 1px solid #000; margin-right: 4px; text-align: center; line-height: 11px; font-size: 9px; }
.check {
    font-family: "DejaVu Sans", sans-serif;
    font-size: 11px;
    line-height: 12px;
}
.office { margin-top: 12px; border: 1px solid #888; padding: 7px 10px 8px; }
.office-title { text-align: center; font-size: 13px; font-weight: bold; margin-bottom: 6px; }
.office td { padding: 5px 4px; }
.principal { text-align: right; margin-top: 18px; font-weight: bold; }
.principal span { display: inline-block; width: 220px; border-top: 1px dotted #000; padding-top: 5px; text-align: center; white-space: nowrap; }
.footer { margin-top: 12px; font-size: 10px; text-align: right; }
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

.stationery {
    --title-color: #4E0911;
    --muted-color: #674A4D;
    --accent-color: #4E0911;
    --panel-color: #F8EFF0;
    --rule-color: #C9A6A9;
    --section-rule-color: #DFCBCD;
    color: #302325;
}
.stationery.shift-one {
    --title-color: #0E49B5;
    --muted-color: #45456B;
    --accent-color: #0E49B5;
    --panel-color: #F0F0F9;
    --rule-color: #B7B7D1;
    --section-rule-color: #D1D1E5;
    color: #23233B;
}
.stationery.shift-two {
    --title-color: #2E4A62;
    --muted-color: #476173;
    --accent-color: #6A9FB5;
    --panel-color: #EDF4F8;
    --rule-color: #AFC7D5;
    --section-rule-color: #C8DCE7;
    color: #23313C;
}
.crest-watermark {
    position: fixed;
    top: 50%;
    left: 50%;
    width: 240px;
    margin: -120px 0 0 -120px;
}
.crest-watermark img { display: block; width: 240px; opacity: 0.07; }
.stationery .header {
    background: var(--panel-color);
    border-top: 3px solid var(--accent-color);
    border-bottom: 1px solid var(--rule-color);
}
.stationery .header-cell { padding: 5px 8px; }
.stationery.shift-two { padding: 0 13px; }
.stationery.shift-two .header,
.stationery.shift-two .family-photo { margin-top: 22px; }
.stationery .school { color: var(--title-color); }
.stationery .school-sub { color: var(--muted-color); }
.stationery .academic {
    background: var(--title-color);
    color: #fff;
    border-bottom: 2px solid #B69364;
    padding: 6px 8px;
    letter-spacing: 0.6px;
}
.stationery .form-number {
    padding: 5px 8px;
    color: var(--title-color);
    background: var(--panel-color);
    border-left: 3px solid #B69364;
}
.stationery .section {
    color: var(--title-color);
    background: var(--panel-color);
    border-left: 3px solid var(--accent-color);
    border-bottom: 1px solid var(--section-rule-color);
    text-align: left;
    padding: 3px 8px;
}
.stationery .page-break ~ .section { margin: 6px 0 4px; }
.stationery .field-table .label,
.stationery .parent-table .parent-label { color: var(--title-color); }
.stationery .field-table .value,
.stationery .parent-table .parent-value,
.stationery .address-value { border-bottom-color: var(--accent-color); }
.stationery .address-table th,
.stationery .parent-table th { color: var(--muted-color); }
.stationery .student-photo,
.stationery .family-photo { border-color: var(--accent-color); background: #fff; }
.stationery .office { border-color: var(--rule-color); background: var(--panel-color); }
.stationery .office-title { color: var(--title-color); }
.stationery .footer { color: var(--muted-color); }
.shift-seal {
    position: absolute;
    left: 18px;
    bottom: 18px;
    width: 74px;
    height: 74px;
}
</style>
</head>
@php
    $admissionShift = strtolower(trim((string) ($student->type ?? '')));
    $pageBorderStyle = match ($admissionShift) {
        'shift 1' => 'shift-one',
        'shift 2' => 'shift-two',
        'any', 'any shift' => 'any-shift',
        default => null,
    };
    [$shiftSeal, $sealInk] = match ($pageBorderStyle) {
        'shift-one' => ['M', '#0E49B5'],
        'any-shift' => ['M/A', '#4E0911'],
        'shift-two' => ['A', '#06065D'],
        default => [null, null],
    };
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
    $logoPath = public_path('images/school/SACS/logo.jpg');
    if (!is_file($logoPath)) $logoPath = public_path('images/school/SACS/logo.png');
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
<body @class(['stationery' => $pageBorderStyle !== null, $pageBorderStyle => $pageBorderStyle !== null])>

@if($pageBorderStyle !== null)
    <div class="page-border {{ $pageBorderStyle }}"></div>
    @if($pageBorderStyle === 'shift-two')
        <div class="page-border shift-two-inner"></div>
    @elseif($pageBorderStyle === 'any-shift')
        <div class="page-border any-shift-inner"></div>
        <div class="border-corner top-left"></div>
        <div class="border-corner top-right"></div>
        <div class="border-corner bottom-left"></div>
        <div class="border-corner bottom-right"></div>
        <div class="border-medallion top"><span></span></div>
        <div class="border-medallion bottom"><span></span></div>
        @foreach(['left', 'right'] as $side)
            @foreach(['upper', 'middle', 'lower'] as $position)
                <div class="border-floral {{ $side }} {{ $position }}">
                    <span class="border-floral-leaves"></span>
                    <span class="border-floral-leaves lower-leaves"></span>
                </div>
            @endforeach
        @endforeach
    @endif
    @if(is_file($logoPath))
        <div class="crest-watermark"><img src="{{ $logoPath }}" alt=""></div>
    @endif
@endif

<!-- PAGE 1 -->
@if($shiftSeal)
    @php
        // Place each letter on the rim because Dompdf does not support SVG textPath.
        $rim = '';
        foreach (['SACS', 'SHIFT'] as $row => $word) {
            $y = $row ? 111 : 19;
            foreach (str_split($word) as $i => $letter) {
                $angle = ($i - (strlen($word) - 1) / 2) * ($row ? -16 : 18);
                $rim .= "<text x='60' y='$y' transform='rotate($angle 60 60)'>$letter</text>";
            }
        }
        [$size, $baseline] = $shiftSeal === 'M/A' ? [28, 69] : [54, 78];
        $sealSvg = <<<SVG
        <svg xmlns="http://www.w3.org/2000/svg" width="120" height="120" viewBox="0 0 120 120">
            <g fill="none" stroke="$sealInk">
                <circle cx="60" cy="60" r="58" stroke-width="3"/>
                <circle cx="60" cy="60" r="53.5" stroke-width="1"/>
                <circle cx="60" cy="60" r="37" stroke-width="1.8"/>
                <path d="M23 33 Q17 41 15 50 M97 33 Q103 41 105 50 M15 70 Q17 78 22 85 M105 70 Q103 78 98 85" stroke-width="1.6"/>
            </g>
            <g fill="$sealInk">
                <path d="M14 53 L16 58 L21 60 L16 62 L14 67 L12 62 L7 60 L12 58 Z
                         M106 53 L108 58 L113 60 L108 62 L106 67 L104 62 L99 60 L104 58 Z"/>
                <g text-anchor="middle" font-family="sans-serif" font-weight="bold" font-size="13">$rim</g>
                <text x="60" y="$baseline" text-anchor="middle" font-family="serif" font-weight="bold" font-size="$size">$shiftSeal</text>
            </g>
        </svg>
        SVG;
    @endphp
    <img class="shift-seal" src="data:image/svg+xml;base64,{{ base64_encode($sealSvg) }}" alt="{{ $shiftSeal }}">
@endif
<table class="header">
<tr>
    <td class="header-cell" style="width:19%; text-align:left;">
        @if(is_file($logoPath)) <img class="logo" src="{{ $logoPath }}" alt="School logo"> @endif
    </td>
    <td class="header-cell" style="width:62%;">
        <div class="school">{{ $receiptHeader }}</div>
        <div class="school-sub">{{ $schoolSubtitle }}</div>
    </td>
    <td class="header-cell" style="width:19%; text-align:right;">
        <table style="width:85px; margin-left:auto;"><tr><td class="student-photo">
            @if($validPhoto) <img src="{{ $photoPath }}" alt="Student photo">
            @else <span class="small-placeholder">STUDENT<br>PHOTO</span> @endif
        </td></tr></table>
    </td>
</tr>
</table>
<div class="academic">{{ $displayClass }} Admission Form ({{ $academicYear }})</div>
<div class="form-number">FORM No. &nbsp; <strong>{{ $formNumber }} @if(!empty($student->adm_form_pk)) ({{ $student->adm_form_pk }}) @endif</strong></div>

<div class="section section-spaced">Student's Profile (Name as per Birth Certificate Only)</div>
<table class="field-table">
<tr><td class="label">First Name</td><td class="value">{{ $student->first_name ?? '' }}</td><td class="label">Middle Name</td><td class="value">{{ $student->mid_name ?? '' }}</td></tr>
<tr><td class="label">Surname</td><td class="value">{{ $student->last_name ?? '' }}</td><td class="label">Gender</td><td class="value">{{ $gender }}</td></tr>
<tr><td class="label">Date of Birth</td><td class="value">{{ $formatDate($student->dob ?? null) }}</td><td class="label">Aadhar UID</td><td class="value">{{ $student->stud_aadhar ?? '' }}</td></tr>
<tr><td class="label">Blood Group</td><td class="value">{{ $student->blood_group ?? '' }}</td><td class="label">Religion</td><td class="value">{{ $student->religion ?? '' }}</td></tr>
<tr><td class="label">Mother Tongue</td><td class="value">{{ $student->mother_tongue ?? '' }}</td><td class="label">Caste</td><td class="value">{{ $student->caste ?? '' }}</td></tr>
<tr><td class="label">Sub-Caste</td><td class="value">{{ $student->subcaste ?? '' }}</td><td class="label">Category</td><td class="value">{{ $student->category ?? '' }}</td></tr>
</table>

<div class="section section-spaced">Parent's Address</div>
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
@if($pageBorderStyle === null)
    <div class="section">Uploaded Documents</div>
@endif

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
