import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildStudentSubjectsExcelSheets,
    buildStudentSubjectsPath,
    classifySubjectItem,
    resolveKpchData,
    summarizeStudentSubjects,
    summarizeVisibleSubjects,
} from '../../resources/js/features/reports/studentSubjects.ts';

test('student subject detail keeps education level in the historical lookup', () => {
    assert.equal(
        buildStudentSubjectsPath('6621000099', 'มัธยมศึกษาตอนปลาย'),
        '/api/v1/students/6621000099/subjects?level=%E0%B8%A1%E0%B8%B1%E0%B8%98%E0%B8%A2%E0%B8%A1%E0%B8%A8%E0%B8%B6%E0%B8%81%E0%B8%A9%E0%B8%B2%E0%B8%95%E0%B8%AD%E0%B8%99%E0%B8%9B%E0%B8%A5%E0%B8%B2%E0%B8%A2',
    );
    assert.equal(
        buildStudentSubjectsPath('A/B 01'),
        '/api/v1/students/A%2FB%2001/subjects',
    );
});

test('classifies passed, transferred, failed, and pending subjects accurately', () => {
    const passed = classifySubjectItem({
        code: 'พท11001', name: 'ภาษาไทย', credits: 3, type: 'compulsory',
        term: '1/2568', registration_status: 'passed', is_transferred: false, grade: '3.5',
    });
    assert.equal(passed.status, 'passed');
    assert.equal(passed.isPassed, true);
    assert.equal(passed.isGraded, true);
    assert.equal(passed.isCompulsory, true);

    const transferredWithoutGrade = classifySubjectItem({
        code: 'ทช11001', name: 'เศรษฐกิจพอเพียง', credits: 1, type: 'compulsory',
        term: '1/2567', registration_status: 'transferred', is_transferred: true, grade: null,
    });
    assert.equal(transferredWithoutGrade.status, 'transferred');
    assert.equal(transferredWithoutGrade.isPassed, true);
    assert.equal(transferredWithoutGrade.isGraded, true);

    const failed = classifySubjectItem({
        code: 'สค12022', name: 'อาเซียนศึกษา', credits: 2, type: 'elective',
        term: '2/2568', registration_status: 'needs_improvement', is_transferred: false, grade: 'มส',
    });
    assert.equal(failed.status, 'failed');
    assert.equal(failed.isPassed, false);
    assert.equal(failed.isGraded, true);
    assert.equal(failed.isFailed, true);
    assert.equal(failed.isCompulsory, false);

    const pending = classifySubjectItem({
        code: 'พค11001', name: 'คณิตศาสตร์', credits: 3, type: 'compulsory',
        term: '2/2569', registration_status: 'registered', is_transferred: false, grade: null,
    });
    assert.equal(pending.status, 'registered');
    assert.equal(pending.isPending, true);
    assert.equal(pending.isGraded, false);
    assert.equal(pending.isPassed, false);
});

test('summarizes earned compulsory and elective credits without duplicating repeated subjects', () => {
    const items = [
        { code: 'พค11001', name: 'คณิตศาสตร์', credits: 3, type: 'compulsory', term: '2/2569', registration_status: 'registered', is_transferred: false, grade: null },
        { code: 'สค12025', name: 'ประวัติศาสตร์ชาติไทย', credits: 2, type: 'elective', term: '2/2569', registration_status: 'registered', is_transferred: false, grade: null },
        { code: 'พค11001', name: 'คณิตศาสตร์', credits: 3, type: 'compulsory', term: '2/2568', registration_status: 'passed', is_transferred: false, grade: '3.0' },
        { code: 'พค11001', name: 'คณิตศาสตร์', credits: 3, type: 'compulsory', term: '1/2568', registration_status: 'needs_improvement', is_transferred: false, grade: '0' },
        { code: 'พท11001', name: 'ภาษาไทย', credits: 3, type: 'compulsory', term: '1/2568', registration_status: 'transferred', is_transferred: true, grade: null },
        { code: 'อช11001', name: 'ช่องทางการเข้าสู่อาชีพ', credits: 2, type: 'elective', term: '1/2568', registration_status: 'passed', is_transferred: false, grade: 'ผ' },
        { code: 'สค12022', name: 'อาเซียนศึกษา', credits: 2, type: 'elective', term: '1/2568', registration_status: 'needs_improvement', is_transferred: false, grade: 'ข' },
    ];

    const summary = summarizeStudentSubjects(items, 'ประถมศึกษา');
    assert.equal(summary.earnedCredits, 8);
    assert.equal(summary.compulsoryEarned, 6);
    assert.equal(summary.electiveEarned, 2);
    assert.equal(summary.compulsoryPassedCount, 2);
    assert.equal(summary.electivePassedCount, 1);
    assert.equal(summary.pendingCredits, 2);
    assert.equal(summary.compulsoryPending, 0);
    assert.equal(summary.electivePending, 2);
    assert.equal(summary.projectedCredits, 10);
    assert.equal(summary.compulsoryProjected, 6);
    assert.equal(summary.electiveProjected, 4);
    assert.equal(summary.projectedRemaining, 38);
    assert.equal(summary.compulsoryProjectedRemaining, 30);
    assert.equal(summary.electiveProjectedRemaining, 8);
    assert.equal(summary.isProjectedComplete, false);
    assert.equal(summary.gradedCount, 5);
    assert.equal(summary.pendingCount, 2);
    assert.equal(summary.failedCount, 2);
    assert.equal(summary.requiredCredits, 48);
    assert.equal(summary.compulsoryRequired, 36);
    assert.equal(summary.electiveRequired, 12);
    assert.equal(summary.compulsoryRemaining, 30);
    assert.equal(summary.electiveRemaining, 10);
    assert.equal(summary.gpax, 3);

    const expectedGraduateSummary = summarizeStudentSubjects([
        { code: 'C1', name: 'บังคับ 1', credits: 30, type: 'compulsory', term: '1/2569', registration_status: 'passed', is_transferred: false, grade: '3.0' },
        { code: 'E1', name: 'เลือก 1', credits: 8, type: 'elective', term: '1/2569', registration_status: 'passed', is_transferred: false, grade: '3.5' },
        { code: 'C2', name: 'บังคับรอผล', credits: 6, type: 'compulsory', term: '2/2569', registration_status: 'registered', is_transferred: false, grade: null },
        { code: 'E2', name: 'เลือกรอผล', credits: 4, type: 'elective', term: '2/2569', registration_status: 'registered', is_transferred: false, grade: null },
    ], 'ประถมศึกษา');
    assert.equal(expectedGraduateSummary.earnedCredits, 38);
    assert.equal(expectedGraduateSummary.pendingCredits, 10);
    assert.equal(expectedGraduateSummary.projectedCredits, 48);
    assert.equal(expectedGraduateSummary.compulsoryProjected, 36);
    assert.equal(expectedGraduateSummary.electiveProjected, 12);
    assert.equal(expectedGraduateSummary.projectedRemaining, 0);
    assert.equal(expectedGraduateSummary.isProjectedComplete, true);

    const visible = summarizeVisibleSubjects(items.slice(2));
    assert.equal(visible.subjectCount, 5);
    assert.equal(visible.compulsoryCredits, 9);
    assert.equal(visible.electiveCredits, 4);
    assert.equal(visible.earnedCredits, 8);
});

test('resolves KPCH data with term sorting and exports summary plus KPCH Excel sheets', () => {
    const kpch = resolveKpchData({
        student: { code: '6650100001', full_name: 'นายทดสอบ ระบบ', level: { id: 1, label: 'ประถมศึกษา' } },
        items: [],
        summary: { subject_count: 0, total_credits: 0, transferred_subjects: 0, passed_subjects: 0 },
        kpch: {
            items: [
                { id: '1', name: 'จิตอาสา 1', term: '1/2568', hours: 80, category: 'activity' },
                { id: '2', name: 'เทียบโอน กพช.', term: '2/2568', hours: 125, category: 'transfer' },
            ],
            summary: {
                total_hours: 205,
                target_hours: 200,
                progress_percent: 100,
                remaining_hours: 0,
                activity_count: 2,
                is_complete: true,
            },
        },
    });
    assert.equal(kpch.items[0].term, '2/2568');
    assert.equal(kpch.summary.is_complete, true);

    const fallbackKpch = resolveKpchData({
        student: { code: '6650100001', academic: { kpch_hours: 120 } },
        items: [],
        summary: { subject_count: 0, total_credits: 0, transferred_subjects: 0, passed_subjects: 0 },
    });
    assert.equal(fallbackKpch.summary.total_hours, 120);
    assert.equal(fallbackKpch.summary.remaining_hours, 80);
    assert.equal(fallbackKpch.summary.is_complete, false);

    const sheets = buildStudentSubjectsExcelSheets({
        studentCode: '6650100001',
        studentName: 'นายทดสอบ ระบบ',
        levelLabel: 'ประถมศึกษา',
        groupLabel: 'ศกร.ตำบลตัวอย่าง',
        filteredItems: [
            { code: 'พท11001', name: 'ภาษาไทย', credits: 3, type: 'compulsory', term: '1/2568', registration_status: 'passed', is_transferred: false, grade: '3.5', exam_attended: true },
        ],
        summary: summarizeStudentSubjects([
            { code: 'พท11001', name: 'ภาษาไทย', credits: 3, type: 'compulsory', term: '1/2568', registration_status: 'passed', is_transferred: false, grade: '3.5', exam_attended: true },
        ], 1),
        kpch,
    });
    assert.deepEqual(sheets.map((sheet) => sheet.name), ['รายวิชาและผลการเรียน', 'สรุปหน่วยกิตและกพช', 'กิจกรรม กพช.']);
    assert.equal(sheets[2].rows[0][3], 'เทียบโอน');
});
