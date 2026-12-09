export type Ksn4Mode = 'subject' | 'group_all';
export type Ksn4Layout = 'full' | 'compact';

export type Ksn4LevelOption = {
    value: number;
    label: string;
};

export type Ksn4GroupOption = {
    code: string;
    name: string;
    label: string;
    student_count: number;
};

export type Ksn4SubjectOption = {
    code: string;
    name: string;
    student_count: number;
    group_count: number;
};

export type Ksn4OptionsPayload = {
    terms: string[];
    selected_term: string | null;
    levels: Ksn4LevelOption[];
    selected_level: number | null;
    groups: Ksn4GroupOption[];
    selected_group: string;
    subjects: Ksn4SubjectOption[];
};

export type Ksn4SignedUrlPayload = {
    url: string;
    pdf_url: string;
    booklet_count: number;
    total_rows: number;
};

export type Ksn4PrintSelection = {
    mode: Ksn4Mode;
    term: string;
    level: string;
    group: string;
    subjectCode: string;
    layout: Ksn4Layout;
    includeScores: boolean;
};

export type Ksn4SelectionSummary = {
    valid: boolean;
    reason?: string;
    bookletCount: number;
    studentCount: number;
    estimatedPages: number;
    subjects: Ksn4SubjectOption[];
};

export const KSN4_MAX_BOOKLETS = 60;
export const KSN4_ROWS_PER_SCORE_PAGE = 18;

export const KSN4_EDUCATION_LEVELS: readonly { value: string; label: string }[] = [
    { value: '1', label: 'ประถมศึกษา' },
    { value: '2', label: 'มัธยมศึกษาตอนต้น' },
    { value: '3', label: 'มัธยมศึกษาตอนปลาย' },
];

export function buildKsn4OptionsPath(params: {
    term?: string;
    level?: string;
    group?: string;
}): string {
    const query = new URLSearchParams();
    if (params.term && params.term !== 'all') query.set('term', params.term);
    if (params.level) query.set('level', params.level);
    if (params.group) query.set('group', params.group);
    const qs = query.toString();
    return qs ? `/api/v1/learning/scores/ksn4/options?${qs}` : '/api/v1/learning/scores/ksn4/options';
}

export function buildKsn4SignedUrlPath(
    selection: Ksn4PrintSelection,
    disposition: 'inline' | 'attachment' = 'inline',
): string {
    const query = new URLSearchParams();
    query.set('mode', selection.mode);
    if (selection.term && selection.term !== 'all') query.set('term', selection.term);
    if (selection.level) query.set('level', selection.level);
    if (selection.group) query.set('group', selection.group);
    if (selection.mode === 'subject' && selection.subjectCode) {
        query.set('subject_code', selection.subjectCode);
    }
    query.set('layout', selection.layout);
    query.set('include_scores', selection.includeScores ? '1' : '0');
    query.set('disposition', disposition);
    return `/api/v1/learning/scores/ksn4/signed-url?${query.toString()}`;
}

export function resolveEffectiveGroup(
    selectedGroup: string,
    groups: Ksn4GroupOption[],
    mode: Ksn4Mode,
): string {
    if (selectedGroup && groups.some((item) => item.code === selectedGroup || item.name === selectedGroup)) {
        return selectedGroup;
    }
    if (groups.length === 1) {
        return groups[0].code;
    }
    if (mode === 'group_all' && groups.length > 0) {
        return groups[0].code;
    }
    return '';
}

export function resolveEffectiveSubject(
    selectedSubject: string,
    subjects: Ksn4SubjectOption[],
): string {
    if (selectedSubject && subjects.some((item) => item.code === selectedSubject)) {
        return selectedSubject;
    }
    return subjects[0]?.code ?? '';
}

export function summarizeKsn4Selection(
    selection: Ksn4PrintSelection,
    subjects: Ksn4SubjectOption[],
): Ksn4SelectionSummary {
    const pagesPerBookletBase = selection.layout === 'full' ? 3 : 1; // Cover (+ Criteria + Moral when full)

    if (!selection.level || !['1', '2', '3'].includes(selection.level)) {
        return { valid: false, reason: 'กรุณาเลือกระดับการศึกษา', bookletCount: 0, studentCount: 0, estimatedPages: 0, subjects: [] };
    }

    if (selection.mode === 'group_all') {
        if (!selection.group) {
            return { valid: false, reason: 'กรุณาเลือกกลุ่มเรียนเพื่อพิมพ์รายวิชาทั้งหมดของกลุ่ม', bookletCount: 0, studentCount: 0, estimatedPages: 0, subjects: [] };
        }
        if (subjects.length === 0) {
            return { valid: false, reason: 'ไม่พบรายวิชาที่ลงทะเบียนในกลุ่มเรียนและระดับที่เลือก', bookletCount: 0, studentCount: 0, estimatedPages: 0, subjects: [] };
        }
        if (subjects.length > KSN4_MAX_BOOKLETS) {
            return { valid: false, reason: `จำนวนรายวิชาเกิน ${KSN4_MAX_BOOKLETS} วิชา กรุณาเลือกพิมพ์แยกเป็นรายวิชา`, bookletCount: subjects.length, studentCount: 0, estimatedPages: 0, subjects };
        }
        let studentCount = 0;
        let estimatedPages = 0;
        for (const subject of subjects) {
            studentCount += subject.student_count;
            estimatedPages += pagesPerBookletBase + Math.max(1, Math.ceil(subject.student_count / KSN4_ROWS_PER_SCORE_PAGE));
        }
        return {
            valid: true,
            bookletCount: subjects.length,
            studentCount,
            estimatedPages,
            subjects,
        };
    }

    if (!selection.subjectCode) {
        return { valid: false, reason: 'กรุณาเลือกรายวิชาที่ต้องการพิมพ์ กศน.4', bookletCount: 0, studentCount: 0, estimatedPages: 0, subjects: [] };
    }
    const matched = subjects.find((item) => item.code === selection.subjectCode);
    if (!matched || matched.student_count === 0) {
        return { valid: false, reason: 'ไม่พบนักศึกษาที่ลงทะเบียนในรายวิชาที่เลือก', bookletCount: 0, studentCount: 0, estimatedPages: 0, subjects: [] };
    }
    const bookletCount = selection.group ? 1 : Math.max(1, matched.group_count);
    if (bookletCount > KSN4_MAX_BOOKLETS) {
        return { valid: false, reason: `จำนวนชุดเอกสารเกิน ${KSN4_MAX_BOOKLETS} กลุ่ม กรุณาเลือกเฉพาะกลุ่มเรียน`, bookletCount, studentCount: matched.student_count, estimatedPages: 0, subjects: [matched] };
    }
    const estimatedScorePages = selection.group
        ? Math.max(1, Math.ceil(matched.student_count / KSN4_ROWS_PER_SCORE_PAGE))
        : Math.max(bookletCount, Math.ceil(matched.student_count / KSN4_ROWS_PER_SCORE_PAGE));
    return {
        valid: true,
        bookletCount,
        studentCount: matched.student_count,
        estimatedPages: bookletCount * pagesPerBookletBase + estimatedScorePages,
        subjects: [matched],
    };
}
