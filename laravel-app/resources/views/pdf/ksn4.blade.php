<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="UTF-8">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 0;
            color: #000;
            font-family: thsarabunnew, "TH Sarabun New", sans-serif;
            font-size: 15pt;
            line-height: 1.25;
        }
        /* ===== Page 1: Cover (กศน. 4-ถ) ===== */
        .cover-code {
            text-align: right;
            font-size: 15pt;
            font-weight: normal;
            margin-bottom: 2mm;
        }
        .cover-garuda {
            text-align: center;
            margin-top: -4mm;
            margin-bottom: 4mm;
        }
        .cover-garuda img {
            height: 27mm;
            width: auto;
        }
        .cover-title {
            text-align: center;
            font-size: 16.5pt;
            font-weight: bold;
            line-height: 1.4;
            margin-bottom: 6mm;
        }
        .cover-info-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 15.5pt;
            margin-bottom: 6mm;
        }
        .cover-info-table td {
            padding: 1.8mm 0 1mm 0;
            vertical-align: bottom;
        }
        .cover-label {
            white-space: nowrap;
            padding-right: 2mm;
        }
        .cover-value {
            border-bottom: 0.35mm dotted #000;
            padding-left: 2.5mm;
            padding-right: 2mm;
        }
        .cover-section-heading {
            font-size: 15.5pt;
            font-weight: bold;
            margin-top: 4.5mm;
            margin-bottom: 2mm;
        }
        .summary-table {
            width: 112mm;
            margin-left: 18mm;
            border-collapse: collapse;
            font-size: 15.5pt;
            margin-bottom: 6.5mm;
        }
        .summary-table td {
            padding: 1.5mm 0 0.8mm 0;
            vertical-align: bottom;
        }
        .summary-label {
            white-space: nowrap;
            width: 50mm;
        }
        .summary-value {
            border-bottom: 0.35mm dotted #000;
            text-align: center;
            width: 44mm;
            padding-bottom: 0.4mm;
        }
        .summary-unit {
            width: 14mm;
            padding-left: 2.5mm;
            white-space: nowrap;
        }
        .decision-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 15.5pt;
            margin-top: 3mm;
        }
        .decision-table td {
            padding: 2.2mm 0 0.8mm 0;
            vertical-align: bottom;
        }
        .sig-line {
            border-bottom: 0.35mm dotted #000;
        }
        .approver-table {
            width: 88mm;
            margin-left: 74mm;
            margin-top: 10mm;
            border-collapse: collapse;
            font-size: 15.5pt;
        }
        .approver-table td {
            padding: 2mm 0 0.8mm 0;
            vertical-align: bottom;
        }

        /* ===== Page 2: Assessment Criteria (การวัดและประเมินผลการเรียนรู้) ===== */
        .criteria-title {
            text-align: center;
            font-size: 17pt;
            font-weight: bold;
            margin-bottom: 4mm;
        }
        .criteria-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14.5pt;
            line-height: 1.32;
        }
        .criteria-table td {
            vertical-align: top;
            padding: 0.9mm 0;
        }
        .criteria-num {
            width: 7mm;
            white-space: nowrap;
        }
        .criteria-sub {
            padding-left: 6mm;
        }
        .grade-scale-table {
            width: 96%;
            margin: 1mm 0 1mm 4mm;
            border-collapse: collapse;
            font-size: 14pt;
            line-height: 1.26;
        }
        .grade-scale-table td {
            padding: 0.55mm 1mm;
            vertical-align: top;
        }

        /* ===== Page 3..N: Score Table (Landscape A4) ===== */
        .score-top-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2.5mm;
        }
        .score-top-table td {
            vertical-align: top;
        }
        .score-main-title {
            text-align: center;
            font-size: 15.5pt;
            font-weight: bold;
            line-height: 1.2;
        }
        .score-ratio-title {
            text-align: center;
            font-size: 14pt;
            font-weight: bold;
            line-height: 1.2;
        }
        .score-page-no {
            text-align: right;
            font-size: 12.5pt;
            white-space: nowrap;
        }
        .score-grid {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5pt;
            table-layout: fixed;
        }
        .score-grid th,
        .score-grid td {
            border: 0.3mm solid #000;
            vertical-align: middle;
        }
        .score-grid th {
            font-weight: bold;
            text-align: center;
            padding: 1.2mm 0.8mm;
        }
        .score-grid th.rotated-th {
            height: 44mm;
            padding: 1.5mm 0.4mm;
            font-size: 12pt;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
        }
        .score-grid td {
            height: 6.7mm;
            padding: 0.7mm 1.2mm;
            line-height: 1.15;
        }
        .col-no {
            width: 11mm;
            text-align: right;
            padding-right: 2mm !important;
        }
        .col-code {
            width: 26mm;
            text-align: center;
            white-space: nowrap;
        }
        .col-name {
            width: 54mm;
            text-align: left;
            padding-left: 2mm !important;
            white-space: nowrap;
            overflow: hidden;
        }
        .col-sub {
            width: 11.5mm;
            text-align: center;
        }
        .col-sum {
            width: 13mm;
            text-align: center;
        }
        .col-remark {
            width: 30.5mm;
            text-align: left;
        }
        .grade-red {
            color: #b91c1c;
            font-weight: bold;
        }

        /* ===== Last Page: Moral Rubric (เกณฑ์หรือข้อบ่งชี้ในการประเมินคุณธรรม) ===== */
        .moral-title {
            text-align: center;
            font-size: 13.5pt;
            font-weight: bold;
            margin-bottom: 2mm;
        }
        .moral-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11pt;
            line-height: 1.18;
        }
        .moral-table th,
        .moral-table td {
            border: 0.3mm solid #000;
            vertical-align: top;
        }
        .moral-table th {
            text-align: center;
            font-weight: bold;
            padding: 1.4mm 2mm;
            font-size: 11.5pt;
        }
        .moral-table td {
            padding: 1.8mm 2.5mm;
        }
        .moral-group {
            font-weight: bold;
            text-decoration: underline;
            margin-top: 1.2mm;
        }
        .moral-group-first {
            font-weight: bold;
            text-decoration: underline;
            margin-top: 0;
        }
        .moral-item {
            font-weight: bold;
            margin-top: 0.7mm;
        }
        .moral-sub {
            padding-left: 2.5mm;
        }
        .moral-rubric-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11pt;
            line-height: 1.28;
        }
        .moral-rubric-table td {
            border: none;
            padding: 1.6mm 0.8mm;
            vertical-align: top;
        }
        .moral-rubric-label {
            width: 19mm;
            font-weight: bold;
            white-space: nowrap;
        }
    </style>
</head>
<body>
@foreach ($booklets as $bookletIndex => $booklet)
    @if ($bookletIndex > 0)
        <pagebreak orientation="P" margin-left="20" margin-right="18" margin-top="14" margin-bottom="14" />
    @endif

    {{-- ==================== PAGE 1: COVER (กศน. 4-ถ) ==================== --}}
    <div class="cover-code">กศน. 4-ถ</div>
    @if (! empty($garuda_path))
        <div class="cover-garuda">
            <img src="{{ $garuda_path }}" alt="ตราครุฑ" />
        </div>
    @endif

    <div class="cover-title">
        เอกสารบันทึกผลการพัฒนาคุณภาพผู้เรียน<br>
        หลักสูตรการศึกษานอกระบบ<br>
        ระดับการศึกษาขั้นพื้นฐาน พุทธศักราช 2551<br>
        {{ $booklet['level_title'] }} &nbsp;&nbsp; ภาคเรียนที่ {{ $booklet['term_no'] !== '' ? $booklet['term_no'] : '......' }} ปีการศึกษา {{ $booklet['term_year'] !== '' ? $booklet['term_year'] : '........' }}
    </div>

    <table class="cover-info-table">
        <tr>
            <td class="cover-label" style="width: 19mm;">สถานศึกษา</td>
            <td class="cover-value" colspan="3">{{ $booklet['school_name'] }}</td>
        </tr>
        <tr>
            <td class="cover-label" style="width: 19mm;">อำเภอ/เขต</td>
            <td class="cover-value" style="width: 58mm;">{{ $booklet['district_name'] }}</td>
            <td class="cover-label" style="width: 15mm; padding-left: 3mm;">จังหวัด</td>
            <td class="cover-value">{{ $booklet['province_name'] }}</td>
        </tr>
        <tr>
            <td class="cover-label">ชื่อกลุ่ม</td>
            <td class="cover-value" colspan="3">{{ $booklet['group_display'] }}</td>
        </tr>
        <tr>
            <td class="cover-label">รหัสวิชา</td>
            <td class="cover-value" style="width: 46mm;">{{ $booklet['subject_code'] }}</td>
            <td class="cover-label" style="width: 24mm; padding-left: 3mm;">สาระ/รายวิชา</td>
            <td class="cover-value">{{ $booklet['subject_name'] }}</td>
        </tr>
    </table>

    <div class="cover-section-heading">สรุปผลการเรียน</div>
    <table class="summary-table">
        <tr>
            <td class="summary-label">จำนวนนักศึกษาทั้งหมด</td>
            <td class="summary-value">{{ $booklet['total_students'] }}</td>
            <td class="summary-unit">คน</td>
        </tr>
        <tr>
            <td class="summary-label">จำนวนนักศึกษาผ่านการประเมิน</td>
            <td class="summary-value">{{ $booklet['passed_students'] }}</td>
            <td class="summary-unit">คน</td>
        </tr>
        <tr>
            <td class="summary-label">จำนวนนักศึกษาไม่ผ่านการประเมิน</td>
            <td class="summary-value">{{ $booklet['failed_students'] }}</td>
            <td class="summary-unit">คน</td>
        </tr>
    </table>

    <div class="cover-section-heading">การตัดสินผลการประเมิน</div>
    <table class="decision-table">
        <tr>
            <td class="sig-line" style="width: 82mm;">&nbsp;</td>
            <td style="padding-left: 3mm;">ครู</td>
        </tr>
        <tr>
            <td class="sig-line" style="width: 82mm;">&nbsp;</td>
            <td style="padding-left: 3mm;">นายทะเบียน</td>
        </tr>
        <tr>
            <td colspan="2" style="padding-top: 4mm;">
                <table style="width: 112mm; border-collapse: collapse; font-size: 15.5pt;">
                    <tr>
                        <td style="white-space: nowrap; width: 42mm;">อนุมัติผลการเรียน &nbsp; เมื่อวันที่</td>
                        <td class="sig-line" style="width: 14mm;">&nbsp;</td>
                        <td style="white-space: nowrap; width: 11mm; padding-left: 1.5mm;">เดือน</td>
                        <td class="sig-line" style="width: 26mm;">&nbsp;</td>
                        <td style="white-space: nowrap; width: 8mm; padding-left: 1.5mm;">พ.ศ.</td>
                        <td class="sig-line" style="width: 14mm;">&nbsp;</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="approver-table">
        <tr>
            <td style="white-space: nowrap; width: 14mm;">(ลงชื่อ)</td>
            <td class="sig-line" style="width: 56mm;">&nbsp;</td>
            <td style="white-space: nowrap; padding-left: 2mm;">ผู้อนุมัติ</td>
        </tr>
        <tr>
            <td style="text-align: right; padding-right: 1mm;">(</td>
            <td class="sig-line">&nbsp;</td>
            <td>)</td>
        </tr>
        <tr>
            <td style="white-space: nowrap;">ตำแหน่ง</td>
            <td class="sig-line">&nbsp;</td>
            <td>&nbsp;</td>
        </tr>
    </table>

    {{-- ==================== PAGE 2: ASSESSMENT CRITERIA ==================== --}}
    @if ($layout === 'full')
        <pagebreak orientation="P" margin-left="20" margin-right="18" margin-top="14" margin-bottom="14" />

        <div class="criteria-title">การวัดและประเมินผลการเรียนรู้</div>

        <table class="criteria-table">
            <tr>
                <td class="criteria-num">1.</td>
                <td>อัตราส่วนคะแนนระหว่างภาคเรียนและปลายภาคเรียน &nbsp; {{ $booklet['midterm_ratio'] }} : {{ $booklet['final_ratio'] }}</td>
            </tr>
            <tr>
                <td class="criteria-num">2.</td>
                <td>การประเมินผลก่อนเรียน ให้ใช้วิธีการที่หลากหลายและเหมาะสมตามสภาพแต่ละหมวดวิชา เพื่อนำผลที่ได้ไปใช้ปรับปรุง ซ่อมเสริม หรือเตรียมความพร้อมของผู้เรียน</td>
            </tr>
            <tr>
                <td class="criteria-num">3.</td>
                <td>
                    การประเมินผลระหว่างภาคเรียน ให้มีการประเมินอย่างต่อเนื่องและดำเนินการควบคู่ไปกับกิจกรรมการเรียนรู้ของผู้เรียน ซึ่งกำหนดวิธีการประเมินและสัดส่วนการให้คะแนน {{ $booklet['midterm_ratio'] }} % ดังนี้
                    @if ($booklet['midterm_ratio'] === 60)
                        <div class="criteria-sub">
                            3.1 ผลงาน/ชิ้นงาน ที่ผู้เรียนไปศึกษาค้นคว้าด้วยตนเอง 15 คะแนน<br>
                            3.2 แบบฝึกหัด 15 คะแนน<br>
                            3.3 การทดสอบย่อย 10 คะแนน<br>
                            3.4 การทำโครงงาน 10 คะแนน<br>
                            3.5 คะแนนสอบกลางภาค 10 คะแนน
                        </div>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="criteria-num">4.</td>
                <td>การประเมินผลปลายภาคเรียน เพื่อทราบผลการเรียนรู้ของผู้เรียนที่ได้เรียนตามสาระและมาตรฐานการเรียนรู้ของแต่ละวิชาโดยภาพรวม โดยใช้แบบทดสอบที่รับจากสำนักงานส่งเสริมการเรียนรู้ประจำจังหวัด{{ $booklet['province_name'] !== '' ? $booklet['province_name'] : '........................' }} คิดเป็นสัดส่วนคะแนน {{ $booklet['final_ratio'] }} %</td>
            </tr>
            <tr>
                <td class="criteria-num">5.</td>
                <td>ผู้เรียนไม่เข้าสอบปลายภาคเรียน หรือคะแนนปลายภาคได้น้อยกว่า ร้อยละ 30 หรือคะแนนรวมระหว่างภาคเรียนและปลายภาคเรียนไม่ถึงร้อยละ 50 ให้ถือว่าไม่ผ่านการประเมิน</td>
            </tr>
            <tr>
                <td class="criteria-num">6.</td>
                <td>
                    การให้ค่าระดับผลการเรียน ให้กำหนดเป็น 8 ระดับ ดังนี้
                    <table class="grade-scale-table">
                        <tr><td style="width: 22mm;">คะแนนร้อยละ</td><td style="width: 17mm; text-align: center;">80-100</td><td style="width: 15mm;">ให้ระดับ</td><td style="width: 10mm; text-align: center;">4</td><td style="width: 15mm;">หมายถึง</td><td style="width: 19mm;">ผลการเรียน</td><td>ดีเยี่ยม</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">75-79</td><td>ให้ระดับ</td><td style="text-align: center;">3.5</td><td>หมายถึง</td><td>ผลการเรียน</td><td>ดีมาก</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">70-74</td><td>ให้ระดับ</td><td style="text-align: center;">3</td><td>หมายถึง</td><td>ผลการเรียน</td><td>ดี</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">65-69</td><td>ให้ระดับ</td><td style="text-align: center;">2.5</td><td>หมายถึง</td><td>ผลการเรียน</td><td>ค่อนข้างดี</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">60-64</td><td>ให้ระดับ</td><td style="text-align: center;">2</td><td>หมายถึง</td><td>ผลการเรียน</td><td>น่าพอใจ</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">55-59</td><td>ให้ระดับ</td><td style="text-align: center;">1.5</td><td>หมายถึง</td><td>ผลการเรียน</td><td>พอใช้</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">50-54</td><td>ให้ระดับ</td><td style="text-align: center;">1</td><td>หมายถึง</td><td>ผลการเรียน</td><td>ผ่านเกณฑ์ขั้นต่ำที่กำหนด</td></tr>
                        <tr><td>คะแนนร้อยละ</td><td style="text-align: center;">0-49</td><td>ให้ระดับ</td><td style="text-align: center;">0</td><td>หมายถึง</td><td>ผลการเรียน</td><td>ต่ำกว่าเกณฑ์ขั้นต่ำที่กำหนด</td></tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td class="criteria-num">7.</td>
                <td>
                    ผู้เรียนที่เข้าสอบปลายภาคเรียนและได้ระดับผลการเรียนเป็น "0"
                    <div class="criteria-sub">
                        7.1 เข้าสอบซ่อม ได้คะแนนรวมระหว่างภาคและสอบซ่อมไม่น้อยกว่าร้อยละ 50 ให้ได้ระดับผลการเรียน "1"<br>
                        7.2 เข้าสอบซ่อม ได้คะแนนรวมระหว่างภาคและสอบซ่อมน้อยกว่าร้อยละ 50 ให้ได้ระดับผลการเรียน "0"<br>
                        7.3 ไม่เข้าสอบซ่อม ให้ได้ระดับผลการเรียนเป็น "0"
                    </div>
                </td>
            </tr>
            <tr>
                <td class="criteria-num">8.</td>
                <td>ผลการประเมินคุณธรรมในแต่ละกลุ่ม ให้เขียนเป็นค่าร้อยละ เช่น 90-90-90-90</td>
            </tr>
            <tr>
                <td class="criteria-num">9.</td>
                <td>บันทึกด้วยหมึกสีน้ำเงิน หรือสีดำเหมือนกันทั้งเล่ม ยกเว้นช่องรวม "มส" "ขส" ระดับผลการเรียนเป็น "0" เขียนด้วยหมึกสีแดง</td>
            </tr>
            <tr>
                <td class="criteria-num">10.</td>
                <td>ขีดเส้นใต้นักศึกษาคนสุดท้าย และให้ครูที่รับผิดชอบนักศึกษาแต่ละกลุ่มลงลายมือชื่อกำกับ และนายทะเบียนลงลายมือชื่อกำกับ</td>
            </tr>
        </table>
    @endif

    {{-- ==================== PAGE 3..N: SCORE SHEET (LANDSCAPE A4) ==================== --}}
    @foreach ($booklet['score_pages'] as $scorePage)
        <pagebreak orientation="L" margin-left="10" margin-right="10" margin-top="10" margin-bottom="10" />

        <table class="score-top-table">
            <tr>
                <td style="width: 28mm;">&nbsp;</td>
                <td style="text-align: center;">
                    <div class="score-main-title">การประเมินผลการเรียน</div>
                    <div class="score-ratio-title">อัตราส่วนคะแนนระหว่างภาคเรียน : ปลายภาค = {{ $booklet['midterm_ratio'] }} : {{ $booklet['final_ratio'] }}</div>
                </td>
                <td class="score-page-no" style="width: 28mm;">หน้าที่ {{ $scorePage['page_number'] }}/{{ $scorePage['total_pages'] }}</td>
            </tr>
        </table>

        <table class="score-grid">
            <thead>
                <tr>
                    <th rowspan="3" class="col-no" style="text-align: center; padding-right: 0.8mm !important;">เลขที่</th>
                    <th rowspan="3" class="col-code">รหัสประจำตัว</th>
                    <th rowspan="3" class="col-name" style="text-align: center; padding-left: 0.8mm !important;">ชื่อ - ชื่อสกุล</th>
                    <th colspan="13">การวัดผลและประเมินผลการเรียนรายวิชา {{ $booklet['subject_code'] }}</th>
                    <th rowspan="3" class="col-remark" style="text-align: center;">หมายเหตุ</th>
                </tr>
                <tr>
                    <th colspan="10">คะแนนระหว่างภาคเรียน</th>
                    <th rowspan="2" class="rotated-th col-sum" text-rotate="90">คะแนนสอบปลายภาค</th>
                    <th rowspan="2" class="rotated-th col-sum" text-rotate="90">รวมคะแนนทั้งสิ้น</th>
                    <th rowspan="2" class="rotated-th col-sum" text-rotate="90">ระดับผลการเรียน</th>
                </tr>
                <tr>
                    @foreach ($assessment_headers as $headerLabel)
                        <th class="rotated-th col-sub" text-rotate="90">{{ $headerLabel }}</th>
                    @endforeach
                    <th class="rotated-th col-sum" text-rotate="90">รวมคะแนนระหว่างภาคเรียน</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($scorePage['rows'] as $row)
                    <tr>
                        <td class="col-no">{{ $row['number'] }}</td>
                        <td class="col-code">{{ $row['student_code'] }}</td>
                        <td class="col-name">{{ $row['full_name'] }}</td>
                        @foreach ($row['assessments'] as $assessmentValue)
                            <td class="col-sub">{{ $assessmentValue }}</td>
                        @endforeach
                        <td class="col-sum">{{ $row['midterm_score'] }}</td>
                        <td class="col-sum">{{ $row['final_exam_score'] }}</td>
                        <td class="col-sum">{{ $row['total_score'] }}</td>
                        <td class="col-sum {{ $row['grade_is_red'] ? 'grade-red' : '' }}">{{ $row['grade'] }}</td>
                        <td class="col-remark">{{ $row['remark'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    {{-- ==================== LAST PAGE: MORAL RUBRIC ==================== --}}
    @if ($layout === 'full')
        <pagebreak orientation="P" margin-left="14" margin-right="14" margin-top="10" margin-bottom="10" />

        <div class="moral-title">เกณฑ์หรือข้อบ่งชี้ในการประเมินคุณธรรม</div>

        <table class="moral-table">
            <thead>
                <tr>
                    <th style="width: 60%;">รายการคุณธรรม</th>
                    <th style="width: 40%;">เกณฑ์หรือพฤติกรรมบ่งชี้ในการประเมินคุณธรรม</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        <div class="moral-group-first">กลุ่มที่ 1 คุณธรรมเพื่อพัฒนาตน</div>
                        <div class="moral-item">1.สะอาด</div>
                        <div class="moral-sub">
                            1.1 รักษาความสะอาดของร่างกาย/เครื่องแต่งกาย<br>
                            1.2 ผลงานที่ได้รับมอบหมายมีความสะอาดและเป็นระเบียบ<br>
                            1.3 รักษาความสะอาดของที่อยู่อาศัย/สถานที่พบกลุ่ม/ศรช.<br>
                            1.4 รักษาความสะอาดของที่สาธารณะ<br>
                            1.5 มีจิตใจแจ่มใส
                        </div>
                        <div class="moral-item">2.สุภาพ</div>
                        <div class="moral-sub">
                            2.1 แสดงกิริยาท่าทางสุภาพ อ่อนน้อมถ่อมตนต่อผู้อื่น ด้วยความมั่นใจในตนเอง<br>
                            2.2 วาจาสุภาพ กล่าวคำขอบคุณหรือขอโทษได้อย่างเหมาะสมตามสถานการณ์<br>
                            2.3 สามารถควบคุมอารมณ์ที่ไม่พึงประสงค์ในสถานการณ์ต่าง ๆ ได้<br>
                            2.4 มีสัมมาคารวะและวางตัวในสังคมได้เหมาะสมกับความเป็นไทย
                        </div>
                        <div class="moral-item">3.กตัญญูกตเวที</div>
                        <div class="moral-sub">
                            3.1 ดูแล/ช่วยเหลือ หรือให้การอุปการะ เอาใจใส่บิดามารดา ผู้มีพระคุณ<br>
                            3.2 ตอบแทนบุญคุณ อาสาช่วยเหลือครูอาจารย์และสถานศึกษา<br>
                            3.3 มีส่วนร่วม ช่วยเหลือและพัฒนาชุมชน สังคมหรือประเทศชาติ<br>
                            3.4 ปฏิบัติตนเป็นพลเมืองดีของประเทศชาติ
                        </div>

                        <div class="moral-group">กลุ่มที่ 2 คุณธรรมเพื่อการพัฒนาการทำงาน</div>
                        <div class="moral-item">4.ขยัน</div>
                        <div class="moral-sub">
                            4.1 ร่วมกิจกรรมการเรียนรู้ การทำงานด้วยความตั้งใจ มีความเพียรพยายาม กระตือรือร้น<br>
                            4.2 ทำงานที่ได้รับมอบหมายได้ถูกต้องและเสร็จทันตามกำหนด<br>
                            4.3 แสวงหาความรู้อย่างต่อเนื่อง<br>
                            4.4 แก้ปัญหาได้ด้วยตนเอง<br>
                            4.5 ใช้เวลาว่างให้เป็นประโยชน์
                        </div>
                        <div class="moral-item">5.ประหยัด</div>
                        <div class="moral-sub">
                            5.1 มีการออม<br>
                            5.2 ทำบัญชีรับ - จ่ายของตนเอง<br>
                            5.3 ใช้จ่ายเงินอย่างมีเหตุผล ไม่ฟุ่มเฟือย<br>
                            5.4 ใช้ทรัพย์สิน สิ่งของของสถานศึกษาและสาธารณะอย่างประหยัด<br>
                            5.5 ใช้ทรัพยากรอย่างคุ้มค่า
                        </div>
                        <div class="moral-item">6.ซื่อสัตย์</div>
                        <div class="moral-sub">
                            6.1 ไม่คัดลอกหรือนำผลงานของผู้อื่นมาเป็นของตนเอง<br>
                            6.2 ตรงต่อเวลา ทั้งต่อตนเองและผู้อื่น<br>
                            6.3 ไม่ทุจริต ประพฤติปฏิบัติตรงต่อหน้าที่<br>
                            6.4 พูดความจริง ปราศจากความลำเอียงหรืออคติ<br>
                            6.5 ไม่เอาสิ่งของของคนอื่นมาเป็นของตนเอง
                        </div>

                        <div class="moral-group">กลุ่มที่ 3 คุณธรรมเพื่อการพัฒนาสังคม</div>
                        <div class="moral-item">7.สามัคคี</div>
                        <div class="moral-sub">
                            7.1 ร่วมกิจกรรมกับหมู่คณะด้วยความเป็นน้ำหนึ่งใจเดียวกัน<br>
                            7.2 เป็นผู้มีเหตุผล ยอมรับความคิดเห็นที่แตกต่างหลากหลาย<br>
                            7.3 มีภาวะความเป็นผู้นำและผู้ตามที่ดี<br>
                            7.4 ยอมรับในบทบาทหน้าที่ของตนเองและของผู้อื่น ตลอดจนยอมรับการตัดสินของกลุ่ม
                        </div>
                        <div class="moral-item">8.มีน้ำใจ</div>
                        <div class="moral-sub">
                            8.1 มีความจริงใจ ไม่เห็นแก่ตัว มีความเอื้อเฟื้อเผื่อแผ่ เอื้ออาทร<br>
                            8.2 ให้ความช่วยเหลือ เอาใจใส่ให้ความสนใจในความเป็นอยู่ของผู้อื่นที่เดือดร้อน<br>
                            8.3 เสียสละเพื่อช่วยเหลือผู้อื่น<br>
                            8.4 ร่วมสร้างสรรค์สิ่งที่ดีงามให้เกิดขึ้นในชุมชน
                        </div>
                        <div class="moral-item">9.วินัย</div>
                        <div class="moral-sub">
                            9.1 ปฏิบัติตามกฎ ระเบียบ ข้อบังคับและข้อตกลงของสถานศึกษาและสังคม<br>
                            9.2 เข้าร่วมกิจกรรมหรือปฏิบัติงานที่ได้รับมอบหมายและตรงต่อเวลา<br>
                            9.3 ปฏิบัติตนถูกต้องตามศีลธรรมที่ดีงาม<br>
                            9.4 เป็นผู้มีความรับผิดชอบต่อตนเอง ชุมชนและสังคม
                        </div>

                        <div class="moral-group">กลุ่มที่ 4 คุณธรรมเพื่อการพัฒนาประเทศชาติ</div>
                        <div class="moral-item">10. รักชาติ ศาสน์ กษัตริย์ ฯ และรักความเป็นไทย</div>
                        <div class="moral-item">11. ยึดมั่นในวิถีชีวิตและการปกครองตามระบอบประชาธิปไตยอันมีพระมหากษัตริย์ทรงเป็นประมุข</div>
                    </td>
                    <td>
                        <div style="margin-bottom: 3mm;">เกณฑ์การประเมินมี 4 ระดับ คือ</div>
                        <table class="moral-rubric-table">
                            <tr>
                                <td class="moral-rubric-label">ดีมาก (3)</td>
                                <td>ผู้เรียนมีพฤติกรรมตามตัวบ่งชี้ ร้อยละ 90 ขึ้นไป ของพฤติกรรมบ่งชี้ในแต่ละคุณธรรม</td>
                            </tr>
                            <tr>
                                <td class="moral-rubric-label">ดี (2)</td>
                                <td>ผู้เรียนมีพฤติกรรมตามตัวบ่งชี้ ร้อยละ 70-89 ของพฤติกรรมบ่งชี้ในแต่ละคุณธรรม</td>
                            </tr>
                            <tr>
                                <td class="moral-rubric-label">พอใช้ (1)</td>
                                <td>ผู้เรียนมีพฤติกรรมตามตัวบ่งชี้ ร้อยละ 50-69 ของพฤติกรรมบ่งชี้ในแต่ละคุณธรรม</td>
                            </tr>
                            <tr>
                                <td class="moral-rubric-label">ปรับปรุง (0)</td>
                                <td>ผู้เรียนมีพฤติกรรมตามตัวบ่งชี้ ร้อยละ 0-49 ของพฤติกรรมบ่งชี้ในแต่ละคุณธรรม</td>
                            </tr>
                            <tr>
                                <td class="moral-rubric-label" style="text-decoration: underline; padding-top: 4mm;">หมายเหตุ</td>
                                <td style="padding-top: 4mm;">ต้องผ่านการประเมินในระดับพอใช้ขึ้นไป</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </tbody>
        </table>
    @endif
@endforeach
</body>
</html>
