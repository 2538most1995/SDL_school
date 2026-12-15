export type SubjectItem = {
    student_code?: string;
    code: string;
    name: string;
    credits: number;
    type: string;
    term: string;
    registration_status: string;
    is_transferred: boolean;
    grade?: string | null;
    exam_attended?: boolean;
};

export type KpchActivityItem = {
    id: string;
    student_code?: string;
    name: string;
    term: string;
    hours: number;
    category: string;
    completed_on?: string | null;
};

export type KpchSummary = {
    total_hours: number;
    target_hours: number;
    progress_percent: number;
    remaining_hours: number;
    activity_count: number;
    is_complete: boolean;
};

export type StudentSubjectsSummary = {
    subject_count: number;
    total_credits: number;
    transferred_subjects: number;
    passed_subjects: number;
    graded_subjects?: number;
    pending_subjects?: number;
    failed_subjects?: number;
    gpax?: number | null;
    earned_credits?: number;
    compulsory_earned_credits?: number;
    elective_earned_credits?: number;
    compulsory_passed_subjects?: number;
    elective_passed_subjects?: number;
    pending_credits?: number;
    compulsory_pending_credits?: number;
    elective_pending_credits?: number;
    projected_credits?: number;
    compulsory_projected_credits?: number;
    elective_projected_credits?: number;
    required_credits?: number;
    compulsory_required_credits?: number;
    elective_required_credits?: number;
    remaining_credits?: number;
    compulsory_remaining_credits?: number;
    elective_remaining_credits?: number;
    projected_remaining_credits?: number;
    compulsory_projected_remaining_credits?: number;
    elective_projected_remaining_credits?: number;
};

export type StudentSubjectsResponse = {
    student: {
        code: string;
        name?: string;
        full_name?: string;
        level?: string | { id: number; label: string };
        group?: string | { code: string; name: string };
        academic?: {
            gpax?: number;
            credits_earned?: number;
            credits_required?: number;
            kpch_hours?: number;
            moral_result?: string;
            compulsory?: { earned: number; required: number; remaining: number };
            elective?: { earned: number; required: number; remaining: number };
        };
    };
    items: SubjectItem[];
    summary: StudentSubjectsSummary;
    kpch?: {
        items: KpchActivityItem[];
        summary: KpchSummary;
    };
};

export type SubjectStatusKind = 'passed' | 'transferred' | 'failed' | 'registered';
export type SubjectViewTab = 'all' | 'graded' | 'pending' | 'transferred' | 'kpch';
export type SubjectTypeFilter = 'all' | 'compulsory' | 'elective';

export type SubjectClassification = {
    status: SubjectStatusKind;
    isPassed: boolean;
    isGraded: boolean;
    isFailed: boolean;
    isPending: boolean;
    isTransferred: boolean;
    isCompulsory: boolean;
    isExamSubject: boolean;
    numericGrade: number | null;
};

export type ComputedSubjectSummary = {
    totalSubjects: number;
    totalCredits: number;
    gradedCount: number;
    passedCount: number;
    pendingCount: number;
    failedCount: number;
    transferredCount: number;
    transferredCredits: number;
    gpax: number | null;
    earnedCredits: number;
    compulsoryEarned: number;
    electiveEarned: number;
    compulsoryPassedCount: number;
    electivePassedCount: number;
    pendingCredits: number;
    compulsoryPending: number;
    electivePending: number;
    projectedCredits: number;
    compulsoryProjected: number;
    electiveProjected: number;
    requiredCredits: number;
    compulsoryRequired: number;
    electiveRequired: number;
    remainingCredits: number;
    compulsoryRemaining: number;
    electiveRemaining: number;
    projectedRemaining: number;
    compulsoryProjectedRemaining: number;
    electiveProjectedRemaining: number;
    isProjectedComplete: boolean;
};

export function buildStudentSubjectsPath(studentCode: string, level = ''): string {
    const params = new URLSearchParams();
    if (level.trim()) params.set('level', level.trim());

    return `/api/v1/students/${encodeURIComponent(studentCode)}/subjects${params.size ? `?${params.toString()}` : ''}`;
}

export function creditRequirementsForLevel(
    level: string | number | { id?: number; label?: string } | null | undefined,
): { total: number; compulsory: number; elective: number } {
    const raw = typeof level === 'object' && level !== null
        ? String(level.id ?? level.label ?? '')
        : String(level ?? '');
    const text = raw.trim();

    if (text === '1' || text.includes('ประถม')) {
        return { total: 48, compulsory: 36, elective: 12 };
    }
    if (text === '2' || text.includes('มัธยมศึกษาตอนต้น') || text.includes('ม.ต้น')) {
        return { total: 56, compulsory: 40, elective: 16 };
    }
    if (text === '3' || text.includes('มัธยมศึกษาตอนปลาย') || text.includes('ม.ปลาย')) {
        return { total: 76, compulsory: 44, elective: 32 };
    }

    return { total: 0, compulsory: 0, elective: 0 };
}

export function classifySubjectItem(item: SubjectItem): SubjectClassification {
    const rawGrade = String(item.grade ?? '').trim();
    const hasGradeValue = rawGrade !== '' && rawGrade !== '-';
    const parsed = Number(rawGrade);
    const numericGrade = hasGradeValue && Number.isFinite(parsed) ? parsed : null;
    const isTransferred = Boolean(item.is_transferred || item.registration_status === 'transferred');
    const isPassedGrade = (numericGrade !== null && numericGrade >= 1) || rawGrade === 'ผ' || rawGrade === 'ผ่าน';
    const isPassed = isTransferred || item.registration_status === 'passed' || isPassedGrade;
    const isGraded = hasGradeValue || isTransferred;
    const isPending = !isGraded;
    const isFailed = isGraded && !isPassed;
    const isCompulsory = item.type === 'compulsory' || item.type === '1' || item.type === 'บังคับ';
    const haystack = `${String(item.code ?? '').trim()} ${String(item.name ?? '').trim()}`.toUpperCase();
    const isExamSubject = haystack.includes('N-NET') || haystack.includes('E-EXAM');

    let status: SubjectStatusKind = 'registered';
    if (isTransferred) {
        status = 'transferred';
    } else if (isPassed) {
        status = 'passed';
    } else if (isFailed) {
        status = 'failed';
    }

    return {
        status,
        isPassed,
        isGraded,
        isFailed,
        isPending,
        isTransferred,
        isCompulsory,
        isExamSubject,
        numericGrade,
    };
}

function roundTwo(value: number): number {
    return Math.round((value + Number.EPSILON) * 100) / 100;
}

export function formatCreditNumber(value: number): string {
    const rounded = Math.round((value + Number.EPSILON) * 10) / 10;
    return Number.isInteger(rounded) ? rounded.toLocaleString('th-TH') : rounded.toLocaleString('th-TH', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
}

export function kpchCategoryLabel(category: string | null | undefined): string {
    const trimmed = String(category ?? '').trim();
    if (!trimmed || trimmed === 'activity') return 'กิจกรรม';
    if (trimmed === 'transfer') return 'เทียบโอน';
    return trimmed;
}

export function compareAcademicTermsDesc(a: string, b: string): number {
    const parse = (value: string) => {
        const match = value.trim().match(/^(\d+)\/(\d{4})$/);
        return match ? [Number(match[2]), Number(match[1])] : [0, 0];
    };
    const [aYear, aSem] = parse(a);
    const [bYear, bSem] = parse(b);
    return bYear - aYear || bSem - aSem || b.localeCompare(a, 'th');
}

export function summarizeStudentSubjects(
    items: SubjectItem[],
    level?: string | number | { id?: number; label?: string } | null,
    serverSummary?: Partial<StudentSubjectsSummary> | null,
): ComputedSubjectSummary {
    const levelRequirements = creditRequirementsForLevel(level);
    const requiredCredits = Number(serverSummary?.required_credits ?? 0) || levelRequirements.total;
    const compulsoryRequired = Number(serverSummary?.compulsory_required_credits ?? 0) || levelRequirements.compulsory;
    const electiveRequired = Number(serverSummary?.elective_required_credits ?? 0) || levelRequirements.elective;

    let totalCredits = 0;
    let transferredCount = 0;
    let transferredCredits = 0;
    let gradedCount = 0;
    let pendingCount = 0;
    let failedCount = 0;
    let weightedPoints = 0;
    let gradedCredits = 0;

    const earnedByCode = new Map<string, { type: 'compulsory' | 'elective'; credits: number }>();
    const pendingCandidates: Array<{ key: string; type: 'compulsory' | 'elective'; credits: number }> = [];

    items.forEach((item, index) => {
        const credits = Math.max(0, Number(item.credits) || 0);
        const info = classifySubjectItem(item);

        totalCredits += credits;
        if (info.isTransferred) {
            transferredCount += 1;
            transferredCredits += credits;
        }
        if (info.isGraded) {
            gradedCount += 1;
        } else {
            pendingCount += 1;
        }
        if (info.isFailed) {
            failedCount += 1;
        }

        if (info.isExamSubject) {
            return;
        }

        if (info.numericGrade !== null && info.numericGrade >= 1) {
            weightedPoints += info.numericGrade * credits;
            gradedCredits += credits;
        }

        const normalizedCode = String(item.code ?? '').trim().toUpperCase();
        const dedupeKey = normalizedCode || `#${index}`;
        const subjectType = info.isCompulsory ? 'compulsory' : 'elective';

        if (info.isPassed) {
            if (!earnedByCode.has(dedupeKey)) {
                earnedByCode.set(dedupeKey, { type: subjectType, credits });
            }
        } else if (info.isPending) {
            pendingCandidates.push({ key: dedupeKey, type: subjectType, credits });
        }
    });

    let compulsoryEarned = 0;
    let electiveEarned = 0;
    let compulsoryPassedCount = 0;
    let electivePassedCount = 0;
    earnedByCode.forEach((entry) => {
        if (entry.type === 'compulsory') {
            compulsoryEarned += entry.credits;
            compulsoryPassedCount += 1;
        } else {
            electiveEarned += entry.credits;
            electivePassedCount += 1;
        }
    });

    const pendingByCode = new Map<string, { type: 'compulsory' | 'elective'; credits: number }>();
    pendingCandidates.forEach((candidate) => {
        if (!earnedByCode.has(candidate.key) && !pendingByCode.has(candidate.key)) {
            pendingByCode.set(candidate.key, { type: candidate.type, credits: candidate.credits });
        }
    });

    let compulsoryPending = 0;
    let electivePending = 0;
    pendingByCode.forEach((entry) => {
        if (entry.type === 'compulsory') {
            compulsoryPending += entry.credits;
        } else {
            electivePending += entry.credits;
        }
    });

    const earnedCredits = roundTwo(compulsoryEarned + electiveEarned);
    const pendingCredits = roundTwo(compulsoryPending + electivePending);
    const projectedCredits = roundTwo(earnedCredits + pendingCredits);
    const compulsoryProjected = roundTwo(compulsoryEarned + compulsoryPending);
    const electiveProjected = roundTwo(electiveEarned + electivePending);
    const roundedRequired = roundTwo(requiredCredits);
    const roundedCompRequired = roundTwo(compulsoryRequired);
    const roundedElecRequired = roundTwo(electiveRequired);

    return {
        totalSubjects: items.length,
        totalCredits: roundTwo(totalCredits),
        gradedCount,
        passedCount: earnedByCode.size,
        pendingCount,
        failedCount,
        transferredCount,
        transferredCredits: roundTwo(transferredCredits),
        gpax: gradedCredits > 0 ? roundTwo(weightedPoints / gradedCredits) : null,
        earnedCredits,
        compulsoryEarned: roundTwo(compulsoryEarned),
        electiveEarned: roundTwo(electiveEarned),
        compulsoryPassedCount,
        electivePassedCount,
        pendingCredits,
        compulsoryPending: roundTwo(compulsoryPending),
        electivePending: roundTwo(electivePending),
        projectedCredits,
        compulsoryProjected,
        electiveProjected,
        requiredCredits: roundedRequired,
        compulsoryRequired: roundedCompRequired,
        electiveRequired: roundedElecRequired,
        remainingCredits: Math.max(0, roundTwo(roundedRequired - earnedCredits)),
        compulsoryRemaining: Math.max(0, roundTwo(roundedCompRequired - compulsoryEarned)),
        electiveRemaining: Math.max(0, roundTwo(roundedElecRequired - electiveEarned)),
        projectedRemaining: Math.max(0, roundTwo(roundedRequired - projectedCredits)),
        compulsoryProjectedRemaining: Math.max(0, roundTwo(roundedCompRequired - compulsoryProjected)),
        electiveProjectedRemaining: Math.max(0, roundTwo(roundedElecRequired - electiveProjected)),
        isProjectedComplete: roundedRequired > 0
            && projectedCredits >= roundedRequired
            && compulsoryProjected >= roundedCompRequired
            && electiveProjected >= roundedElecRequired,
    };
}

export function summarizeVisibleSubjects(items: SubjectItem[]): {
    subjectCount: number;
    totalCredits: number;
    compulsoryCredits: number;
    electiveCredits: number;
    compulsoryCount: number;
    electiveCount: number;
    earnedCredits: number;
} {
    let totalCredits = 0;
    let compulsoryCredits = 0;
    let electiveCredits = 0;
    let compulsoryCount = 0;
    let electiveCount = 0;
    const earnedByCode = new Map<string, number>();

    items.forEach((item, index) => {
        const credits = Math.max(0, Number(item.credits) || 0);
        const info = classifySubjectItem(item);
        totalCredits += credits;
        if (info.isCompulsory) {
            compulsoryCredits += credits;
            compulsoryCount += 1;
        } else {
            electiveCredits += credits;
            electiveCount += 1;
        }
        if (info.isPassed && !info.isExamSubject) {
            const key = String(item.code ?? '').trim().toUpperCase() || `#${index}`;
            if (!earnedByCode.has(key)) {
                earnedByCode.set(key, credits);
            }
        }
    });

    let earnedCredits = 0;
    earnedByCode.forEach((credits) => {
        earnedCredits += credits;
    });

    return {
        subjectCount: items.length,
        totalCredits: roundTwo(totalCredits),
        compulsoryCredits: roundTwo(compulsoryCredits),
        electiveCredits: roundTwo(electiveCredits),
        compulsoryCount,
        electiveCount,
        earnedCredits: roundTwo(earnedCredits),
    };
}

export function resolveKpchData(response?: StudentSubjectsResponse | null): {
    items: KpchActivityItem[];
    summary: KpchSummary;
} {
    const items = [...(response?.kpch?.items ?? [])].sort((left, right) => compareAcademicTermsDesc(left.term || '', right.term || ''));
    const targetHours = Number(response?.kpch?.summary?.target_hours ?? 200) || 200;
    const rawHours = response?.kpch?.summary?.total_hours
        ?? response?.student?.academic?.kpch_hours
        ?? items.reduce((sum, item) => sum + (Number(item.hours) || 0), 0);
    const totalHours = Math.round((Math.max(0, Number(rawHours) || 0) + Number.EPSILON) * 10) / 10;
    const remainingHours = Math.max(0, Math.round((targetHours - totalHours + Number.EPSILON) * 10) / 10);
    const progressPercent = Math.round((Math.min(100, (totalHours / targetHours) * 100) + Number.EPSILON) * 10) / 10;

    return {
        items,
        summary: {
            total_hours: totalHours,
            target_hours: targetHours,
            progress_percent: progressPercent,
            remaining_hours: remainingHours,
            activity_count: response?.kpch?.summary?.activity_count ?? items.length,
            is_complete: response?.kpch?.summary?.is_complete ?? totalHours >= targetHours,
        },
    };
}

export function subjectStatusLabel(status: SubjectStatusKind): string {
    switch (status) {
        case 'transferred':
            return 'วิชาเทียบโอน';
        case 'passed':
            return 'สอบผ่าน';
        case 'failed':
            return 'ไม่ผ่าน / ปรับปรุง';
        default:
            return 'ลงทะเบียน (รอผล)';
    }
}

export type ExcelSheetSpec = {
    name: string;
    columns: string[];
    rows: Array<Array<string | number>>;
};

export function buildStudentSubjectsExcelSheets(params: {
    studentCode: string;
    studentName: string;
    levelLabel: string;
    groupLabel: string;
    filteredItems: SubjectItem[];
    summary: ComputedSubjectSummary;
    kpch: { items: KpchActivityItem[]; summary: KpchSummary };
}): ExcelSheetSpec[] {
    const { studentCode, studentName, levelLabel, groupLabel, filteredItems, summary, kpch } = params;

    const subjectRows = filteredItems.map((item, index) => {
        const info = classifySubjectItem(item);
        return [
            index + 1,
            item.code,
            item.name,
            info.isCompulsory ? 'วิชาบังคับ' : 'วิชาเลือก',
            Number(item.credits) || 0,
            item.term || '-',
            subjectStatusLabel(info.status),
            item.grade !== null && item.grade !== undefined && String(item.grade).trim() !== '' ? String(item.grade) : '-',
            item.exam_attended ? 'เข้าสอบ' : '-',
        ];
    });

    const overviewRows: Array<Array<string | number>> = [
        ['รหัสนักศึกษา', studentCode, ''],
        ['ชื่อ - สกุล', studentName || '-', ''],
        ['ระดับการศึกษา', levelLabel || '-', ''],
        ['กลุ่มเรียน', groupLabel || '-', ''],
        ['เกรดเฉลี่ยสะสม (GPAX)', summary.gpax !== null ? summary.gpax.toFixed(2) : '-', ''],
        ['หน่วยกิตที่เรียนไปแล้วทั้งหมด (ผ่านแล้ว)', summary.earnedCredits, summary.requiredCredits > 0 ? `เกณฑ์ ${summary.requiredCredits} นก. (ขาด ${summary.remainingCredits} นก.)` : ''],
        ['หน่วยกิตวิชาบังคับ (ผ่านแล้ว)', summary.compulsoryEarned, summary.compulsoryRequired > 0 ? `เกณฑ์ ${summary.compulsoryRequired} นก. (ขาด ${summary.compulsoryRemaining} นก.)` : ''],
        ['หน่วยกิตวิชาเลือก (ผ่านแล้ว)', summary.electiveEarned, summary.electiveRequired > 0 ? `เกณฑ์ ${summary.electiveRequired} นก. (ขาด ${summary.electiveRemaining} นก.)` : ''],
        ['หน่วยกิตที่กำลังลงทะเบียน (รอผล)', summary.pendingCredits, `บังคับ ${summary.compulsoryPending} นก. · เลือก ${summary.electivePending} นก.`],
        ['รวมหน่วยกิตที่ลงทะเบียนไปแล้วทั้งหมด (ผ่านแล้ว + รอผล)', summary.projectedCredits, summary.requiredCredits > 0 ? (summary.isProjectedComplete ? `ครบเกณฑ์ ${summary.requiredCredits} นก.` : `เกณฑ์ ${summary.requiredCredits} นก. (ยังขาด ${summary.projectedRemaining} นก.)`) : ''],
        ['รวมวิชาบังคับ (ผ่านแล้ว + รอผล)', summary.compulsoryProjected, summary.compulsoryRequired > 0 ? `เกณฑ์ ${summary.compulsoryRequired} นก. (ขาดอีก ${summary.compulsoryProjectedRemaining} นก.)` : ''],
        ['รวมวิชาเลือก (ผ่านแล้ว + รอผล)', summary.electiveProjected, summary.electiveRequired > 0 ? `เกณฑ์ ${summary.electiveRequired} นก. (ขาดอีก ${summary.electiveProjectedRemaining} นก.)` : ''],
        ['ชั่วโมง กพช. สะสม', kpch.summary.total_hours, kpch.summary.is_complete ? `ผ่านเกณฑ์ ${kpch.summary.target_hours} ชม.` : `ขาดอีก ${kpch.summary.remaining_hours} ชม. (เกณฑ์ ${kpch.summary.target_hours} ชม.)`],
    ];

    const sheets: ExcelSheetSpec[] = [
        {
            name: 'รายวิชาและผลการเรียน',
            columns: ['ลำดับ', 'รหัสวิชา', 'ชื่อรายวิชา', 'ประเภทวิชา', 'หน่วยกิต', 'ภาคเรียน', 'สถานะ', 'ผลการเรียน', 'การเข้าสอบ'],
            rows: subjectRows,
        },
        {
            name: 'สรุปหน่วยกิตและกพช',
            columns: ['รายการ', 'จำนวน / ค่า', 'หมายเหตุ / เกณฑ์'],
            rows: overviewRows,
        },
    ];

    if (kpch.items.length > 0) {
        sheets.push({
            name: 'กิจกรรม กพช.',
            columns: ['ลำดับ', 'ภาคเรียน', 'ชื่อกิจกรรม กพช.', 'ประเภท', 'ชั่วโมง'],
            rows: kpch.items.map((activity, index) => [
                index + 1,
                activity.term || '-',
                activity.name || 'ไม่ระบุชื่อกิจกรรม',
                kpchCategoryLabel(activity.category),
                Number(activity.hours) || 0,
            ]),
        });
    }

    return sheets;
}
