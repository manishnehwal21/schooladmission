<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admission Form - {{ $student->form_id ?? '' }}</title>

    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: "DejaVu Serif", serif;
            color: #000;
            font-size: 14px;
        }

        .pdfdiv {
            position: relative;
            width: 210mm;
            height: 296mm;
            page-break-after: always;
        }

        .pdfdiv:last-child {
            page-break-after: auto;
        }

        .page-background {
            position: absolute;
            top: 0;
            left: 0;
            width: 210mm;
            height: 296mm;
            z-index: -1;
        }

        .page-content {
    padding: 38mm 12mm 10mm;
}

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            background-color: #fff;
        }

        td {
            padding: 3px;
            vertical-align: middle;
            word-wrap: break-word;
            font-size: 14px;
        }

        .statistics_line {
            text-transform: uppercase;
            border-bottom: 1px dotted #000;
            padding: 3px;
            min-height: 18px;
            text-align: center;
            word-wrap: break-word;
        }

        .section-title {
            text-align: center;
            font-size: 15px;
            font-weight: bold;
            margin: 16px 0 8px;
        }

        .photo-row {
            height: 100px;
            text-align: right;
        }

        .student-photo {
            max-width: 100px;
            max-height: 100px;
        }

        .photo-placeholder {
            display: inline-block;
            width: 90px;
            height: 100px;
            border: 1px solid #777;
            text-align: center;
            font-size: 11px;
            line-height: 1.5;
        }

        .academic-year {
            text-align: center;
            font-size: 17px;
            font-weight: bold;
            margin: 10px 0 14px;
        }

        .form-details td {
            font-size: 14px;
            padding: 5px 3px;
        }

        .student-fields td {
            padding: 6px 3px;
            font-size: 13px;
        }

        .name-fields td {
            font-size: 11px;
            padding: 6px 2px;
        }

        .address-table td {
            width: 50%;
            padding: 7px 10px;
            text-align: center;
            vertical-align: top;
            font-size: 13px;
        }

        .address-value {
            min-height: 35px;
            line-height: 1.4;
        }

        .parent-table td {
            padding: 6px 4px;
            font-size: 12px;
        }

        .parent-label {
            width: 30%;
        }

        .parent-value {
            width: 35%;
            text-align: center;
        }

        .sibling-table td {
            font-size: 12px;
            padding: 6px 4px;
        }

        .family-photo-table {
            width: 400px;
            margin: 10mm auto 22px;
        }

        .family-photo-table td {
            height: 208px;
            border: 1px solid #000;
            text-align: center;
            padding: 0;
        }

        .family-photo {
            max-width: 395px;
            max-height: 208px;
        }

        .office-table {
            margin-top: 16px;
        }

        .office-table td {
            border: 1px solid #000;
            padding: 7px;
            font-size: 14px;
        }

        .office-table .office-row td {
            height: 40px;
        }

        .declaration {
            margin-top: 26px;
            font-size: 14px;
            line-height: 1.5;
            text-align: justify;
        }

        .declaration-title {
            text-align: center;
            margin-bottom: 10px;
        }

        .signature-table {
            margin-top: 35px;
        }

        .signature-table td {
            width: 50%;
            padding: 7px 18px;
            font-size: 13px;
        }

        .signature-line {
            height: 25px;
            border-bottom: 1px dotted #000;
        }

        .date-table {
            width: 48%;
            margin-top: 16px;
        }

        .date-table td {
            font-size: 13px;
        }
        .section-title {
    margin: 10px 0 5px;
}

.student-fields td {
    padding: 4px 3px;
}

.parent-table td {
    padding: 4px;
}

.address-table td {
    padding: 5px 10px;
}
    </style>
</head>

<body>
@php
    $formNumber = $student->form_id ?? '';
    $academicYear = $student->academic_yr ?? '';
    $displayClass = $className ?? $student->class_name ?? '';

    $gender = match (strtoupper(trim((string) ($student->gender ?? '')))) {
        'M', 'MALE' => 'Male',
        'F', 'FEMALE' => 'Female',
        'O', 'OTHER' => 'Other',
        default => $student->gender ?? '',
    };

    $formatDate = function ($date) {
        if (empty($date)) {
            return '';
        }

        try {
            return \Carbon\Carbon::parse($date)->format('d-m-Y');
        } catch (\Throwable $e) {
            return (string) $date;
        }
    };

    $presentAddress = collect([
        $student->locality ?? '',
        $student->city ?? '',
        $student->state ?? '',
        $student->pincode ?? '',
    ])
        ->filter(fn ($value) => trim((string) $value) !== '')
        ->implode(', ');

    $backgroundPath = public_path('uploads/HSCS_Adm_bg.jpg');
    $hasBackground = is_file($backgroundPath);

    $photoPath = $studentPhotoPath ?? null;
    $familyPath = $familyPhotoPath ?? null;

    $validPhoto = is_string($photoPath) && is_file($photoPath);
    $validFamily = is_string($familyPath) && is_file($familyPath);
@endphp

{{-- PAGE 1 --}}
<div class="pdfdiv">
    @if($hasBackground)
        <img class="page-background"
             src="{{ $backgroundPath }}"
             alt="">
    @endif

    <div class="page-content">
        <table>
            <tr>
                <td class="photo-row">
                    @if($validPhoto)
                        <img class="student-photo"
                             src="{{ $photoPath }}"
                             alt="Student photo">
                    @else
                        <span class="photo-placeholder">
                            STUDENT<br>PHOTO
                        </span>
                    @endif
                </td>
            </tr>
        </table>

        <div class="academic-year">
            Academic Year ({{ $academicYear }})
        </div>

        <table class="form-details">
            <tr>
                <td style="width:50%;">
                    FORM No. <strong>{{ $formNumber }}</strong>
                </td>
                <td style="width:50%;">
                    Admission sought for class:
                    <strong>{{ strtoupper((string) $displayClass) }}</strong>
                </td>
            </tr>
        </table>

        <div class="section-title">
            STUDENT'S PROFILE (NAME AS PER BIRTH CERTIFICATE ONLY)
        </div>

        <table class="name-fields">
            <tr>
                <td style="width:16%;">FIRST NAME :</td>
                <td style="width:17%;">
                    <div class="statistics_line">
                        {{ $student->first_name ?? '' }}
                    </div>
                </td>

                <td style="width:18%;">MIDDLE NAME :</td>
                <td style="width:17%;">
                    <div class="statistics_line">
                        {{ $student->mid_name ?? '' }}
                    </div>
                </td>

                <td style="width:14%;">SURNAME :</td>
                <td style="width:18%;">
                    <div class="statistics_line">
                        {{ $student->last_name ?? '' }}
                    </div>
                </td>
            </tr>
        </table>

        <table class="student-fields">
            <colgroup>
                <col style="width:20%;">
                <col style="width:30%;">
                <col style="width:26%;">
                <col style="width:24%;">
            </colgroup>

            <tr>
                <td>GENDER :</td>
                <td>
                    <div class="statistics_line">{{ $gender }}</div>
                </td>
                <td>DATE OF BIRTH :</td>
                <td>
                    <div class="statistics_line">
                        {{ $formatDate($student->dob ?? null) }}
                    </div>
                </td>
            </tr>

            <tr>
                <td>AADHAR UID :</td>
                <td>
                    <div class="statistics_line">
                        {{ $student->stud_aadhar ?? '' }}
                    </div>
                </td>
                <td>BLOOD GROUP :</td>
                <td>
                    <div class="statistics_line">
                        {{ $student->blood_group ?? '' }}
                    </div>
                </td>
            </tr>

            <tr>
                <td>RELIGION :</td>
                <td>
                    <div class="statistics_line">
                        {{ $student->religion ?? '' }}
                    </div>
                </td>
                <td>MOTHER TONGUE :</td>
                <td>
                    <div class="statistics_line">
                        {{ $student->mother_tongue ?? '' }}
                    </div>
                </td>
            </tr>

            <tr>
                <td>CASTE :</td>
                <td>
                    <div class="statistics_line">
                        {{ $student->caste ?? '' }}
                    </div>
                </td>
                <td>SUB-CASTE :</td>
                <td>
                    <div class="statistics_line">
                        {{ $student->subcaste ?? '' }}
                    </div>
                </td>
            </tr>
        </table>

        <div class="section-title">PARENT'S ADDRESS</div>

        <table class="address-table">
            <tr>
                <td><u>PRESENT ADDRESS :</u></td>
                <td><u>PERMANENT ADDRESS :</u></td>
            </tr>
            <tr>
                <td>
                    <div class="statistics_line address-value">
                        {{ $presentAddress }}
                    </div>
                </td>
                <td>
                    <div class="statistics_line address-value">
                        {{ $student->perm_address ?? '' }}
                    </div>
                </td>
            </tr>
        </table>

        <div class="section-title">PARENT'S PROFILE</div>

        <table class="parent-table">
            <tr>
                <td class="parent-label"></td>
                <td class="parent-value"><u>FATHER</u></td>
                <td class="parent-value"><u>MOTHER</u></td>
            </tr>

            @foreach([
                ['NAME', 'father_name', 'mother_name'],
                ['QUALIFICATION', 'f_qualification', 'm_qualification'],
                ['AADHAR UID', 'f_aadhar_no', 'm_aadhar_no'],
                ['OCCUPATION', 'father_occupation', 'mother_occupation'],
                ['MOBILE NUMBER', 'f_mobile', 'm_mobile'],
                ['EMAIL ID', 'f_email', 'm_emailid'],
            ] as [$label, $fatherField, $motherField])
                <tr>
                    <td class="parent-label">{{ $label }}</td>
                    <td class="parent-value">
                        <div class="statistics_line">
                            {{ $student->{$fatherField} ?? '' }}
                        </div>
                    </td>
                    <td class="parent-value">
                        <div class="statistics_line">
                            {{ $student->{$motherField} ?? '' }}
                        </div>
                    </td>
                </tr>
            @endforeach
        </table>

        @if(strtoupper(trim((string) ($student->sibling ?? 'N'))) === 'Y')
            <div class="section-title">SIBLING DETAILS</div>

            <table class="sibling-table">
                <tr>
                    <td style="width:43%;">
                        SIBLING STUDYING IN THIS SCHOOL :
                    </td>
                    <td style="width:57%;">
                        <div class="statistics_line">
                            {{ $siblingDisplay ?? $student->sibling_student_id ?? '' }}

                            @if(!empty($siblingClassSection))
                                ({{ $siblingClassSection }})
                            @endif
                        </div>
                    </td>
                </tr>
            </table>
        @endif
    </div>
</div>

{{-- PAGE 2 --}}
<div class="pdfdiv">
    @if($hasBackground)
        <img class="page-background"
             src="{{ $backgroundPath }}"
             alt="">
    @endif

    <div class="page-content">
        <table class="family-photo-table">
            <tr>
                <td>
                    @if($validFamily)
                        <img class="family-photo"
                             src="{{ $familyPath }}"
                             alt="Family photo">
                    @else
                        FAMILY PHOTOGRAPH
                    @endif
                </td>
            </tr>
        </table>

        <table class="office-table">
            <tr>
                <td colspan="2" style="text-align:center;">
                    FOR OFFICE USE ONLY
                </td>
            </tr>
            <tr class="office-row">
                <td style="width:45%;">Application Received By :</td>
                <td style="width:55%;"></td>
            </tr>
            <tr class="office-row">
                <td>Date of Submission :</td>
                <td></td>
            </tr>
            <tr class="office-row">
                <td>Documents Verified By :</td>
                <td></td>
            </tr>
            <tr class="office-row">
                <td>Remarks :</td>
                <td></td>
            </tr>
        </table>

        <div class="declaration">
            <div class="declaration-title">DECLARATION</div>

            I/we hereby certify that the above information provided by
            me/us is correct and I/we understand that if the information
            is found to be incorrect or false, the ward shall be
            automatically debarred from admission process/selection
            without any correspondence in this regard.
            <br>
            I/we understand that the registration/short listing does not
            guarantee admission to my/our ward. I/We accept the admission
            process undertaken by the school and the decision taken by
            the school authorities.
        </div>

        <table class="signature-table">
            <tr>
                <td><div class="signature-line"></div></td>
                <td><div class="signature-line"></div></td>
            </tr>
            <tr>
                <td><strong>Father's Sign.</strong></td>
                <td><strong>Mother's Sign.</strong></td>
            </tr>
        </table>

        <table class="date-table">
            <tr>
                <td style="width:20%;"><strong>Date</strong></td>
                <td style="width:80%;">
                    <div class="statistics_line">
                        {{ $formatDate($student->application_date ?? null) }}
                    </div>
                </td>
            </tr>
        </table>
    </div>
</div>
</body>
</html>