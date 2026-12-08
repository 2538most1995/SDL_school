export const subjectTypes = {
    compulsory: 'วิชาบังคับ',
    elective: 'วิชาเลือก',
} as const;

export const educationLevels = [
    { value: '1', label: 'ประถมศึกษา' },
    { value: '2', label: 'มัธยมศึกษาตอนต้น' },
    { value: '3', label: 'มัธยมศึกษาตอนปลาย' },
] as const;

export type SubjectType = keyof typeof subjectTypes;

export type FinalExamAverageRow = {
    term: string;
    level: number;
    level_label: string;
    subject_code: string;
    subject_name: string;
    subject_type: SubjectType | null;
    exam_count: number;
    average_final_score: number;
};

export type FinalExamAverageReport = {
    selected_term: string | null;
    terms: string[];
    rows: FinalExamAverageRow[];
};

export type SortDirection = 'ascending' | 'descending';

export type SortState<K extends string> = {
    key: K;
    direction: SortDirection;
} | null;

export type AverageSortKey =
    | 'term'
    | 'subject'
    | 'level'
    | 'subject_type'
    | 'exam_count'
    | 'average_final_score';

export type ComparisonStatus = 'higher' | 'lower' | 'equal' | 'base_only' | 'compare_only';

export type ComparisonFilter = 'all' | 'matched' | 'higher' | 'lower' | 'equal' | 'single_term';

export type ComparisonSortKey =
    | 'subject'
    | 'level'
    | 'subject_type'
    | 'base_exam_count'
    | 'base_average'
    | 'compare_exam_count'
    | 'compare_average'
    | 'difference';

export type FinalExamComparisonRow = {
    key: string;
    level: number;
    level_label: string;
    subject_code: string;
    subject_name: string;
    subject_type: SubjectType | null;
    base_exam_count: number | null;
    base_average: number | null;
    compare_exam_count: number | null;
    compare_average: number | null;
    difference: number | null;
    status: ComparisonStatus;
};

export type ComparisonSummary = {
    total: number;
    matched: number;
    higher: number;
    lower: number;
    equal: number;
    baseOnly: number;
    compareOnly: number;
    singleTerm: number;
};

const thaiCollator = new Intl.Collator('th-TH', {
    numeric: true,
    sensitivity: 'base',
});

export function termSortKey(term: string): number {
    const match = /^(\d{1,2})\/(\d{4})$/.exec(term.trim());
    if (!match) return 0;

    return Number(match[2]) * 10 + Number(match[1]);
}

export function subjectTypeLabel(type: SubjectType | null): string {
    return (type && subjectTypes[type]) || 'ไม่ระบุประเภท';
}

function subjectTypeRank(type: SubjectType | null): number {
    if (type === 'compulsory') return 0;
    if (type === 'elective') return 1;
    return 2;
}

export function defaultAverageSortDirection(key: AverageSortKey): SortDirection {
    return key === 'average_final_score' || key === 'exam_count' || key === 'term'
        ? 'descending'
        : 'ascending';
}

export function defaultComparisonSortDirection(key: ComparisonSortKey): SortDirection {
    return key === 'base_exam_count'
        || key === 'base_average'
        || key === 'compare_exam_count'
        || key === 'compare_average'
        || key === 'difference'
        ? 'descending'
        : 'ascending';
}

export function toggleSortState<K extends string>(
    current: SortState<K>,
    key: K,
    defaultDirection: SortDirection,
): NonNullable<SortState<K>> {
    if (current?.key === key) {
        return {
            key,
            direction: current.direction === 'ascending' ? 'descending' : 'ascending',
        };
    }

    return { key, direction: defaultDirection };
}

function compareNullableNumber(
    left: number | null,
    right: number | null,
    direction: SortDirection,
): number {
    if (left === null && right === null) return 0;
    if (left === null) return 1;
    if (right === null) return -1;

    const factor = direction === 'ascending' ? 1 : -1;
    return factor * (left - right);
}

function compareSubjectType(
    left: SubjectType | null,
    right: SubjectType | null,
    direction: SortDirection,
): number {
    if (left === null && right === null) return 0;
    if (left === null) return 1;
    if (right === null) return -1;

    const factor = direction === 'ascending' ? 1 : -1;
    return factor * (subjectTypeRank(left) - subjectTypeRank(right));
}

function compareSubjectIdentity(
    left: Pick<FinalExamAverageRow, 'subject_code' | 'subject_name'>,
    right: Pick<FinalExamAverageRow, 'subject_code' | 'subject_name'>,
): number {
    return thaiCollator.compare(left.subject_code, right.subject_code)
        || thaiCollator.compare(left.subject_name, right.subject_name);
}

export function sortAverageRows(
    rows: readonly FinalExamAverageRow[],
    sort: SortState<AverageSortKey>,
): FinalExamAverageRow[] {
    if (!sort) return [...rows];

    const factor = sort.direction === 'ascending' ? 1 : -1;

    return [...rows].sort((left, right) => {
        let primary = 0;

        switch (sort.key) {
            case 'term':
                primary = factor * (termSortKey(left.term) - termSortKey(right.term));
                break;
            case 'subject':
                primary = factor * compareSubjectIdentity(left, right);
                break;
            case 'level':
                primary = factor * (left.level - right.level);
                break;
            case 'subject_type':
                primary = compareSubjectType(left.subject_type, right.subject_type, sort.direction);
                break;
            case 'exam_count':
                primary = factor * (left.exam_count - right.exam_count);
                break;
            case 'average_final_score':
                primary = factor * (left.average_final_score - right.average_final_score);
                break;
        }

        return primary
            || (termSortKey(right.term) - termSortKey(left.term))
            || (left.level - right.level)
            || compareSubjectIdentity(left, right);
    });
}

export function pickDefaultComparisonTerms(
    terms: readonly string[],
    currentTerm?: string,
): { baseTerm: string; compareTerm: string } | null {
    const normalized = Array.from(
        new Set(terms.map((value) => value.trim()).filter((value) => value !== '' && value !== 'all')),
    ).sort((left, right) => termSortKey(right) - termSortKey(left));

    if (normalized.length < 2) return null;

    const currentIndex = currentTerm && currentTerm !== 'all' ? normalized.indexOf(currentTerm) : -1;

    if (currentIndex >= 0 && currentIndex < normalized.length - 1) {
        return {
            baseTerm: normalized[currentIndex + 1],
            compareTerm: normalized[currentIndex],
        };
    }

    if (currentIndex === normalized.length - 1) {
        return {
            baseTerm: normalized[currentIndex],
            compareTerm: normalized[currentIndex - 1],
        };
    }

    return {
        baseTerm: normalized[1],
        compareTerm: normalized[0],
    };
}

export function buildComparisonRows(
    baseRows: readonly FinalExamAverageRow[],
    compareRows: readonly FinalExamAverageRow[],
): FinalExamComparisonRow[] {
    const baseByKey = new Map<string, FinalExamAverageRow>();
    const compareByKey = new Map<string, FinalExamAverageRow>();
    const keys = new Set<string>();

    for (const row of baseRows) {
        const key = `${row.level}|${row.subject_code}`;
        baseByKey.set(key, row);
        keys.add(key);
    }

    for (const row of compareRows) {
        const key = `${row.level}|${row.subject_code}`;
        compareByKey.set(key, row);
        keys.add(key);
    }

    const result: FinalExamComparisonRow[] = [];

    for (const key of keys) {
        const base = baseByKey.get(key) ?? null;
        const compare = compareByKey.get(key) ?? null;
        const primary = compare ?? base;
        if (!primary) continue;

        const preferredName = compare && compare.subject_name !== compare.subject_code
            ? compare.subject_name
            : base && base.subject_name !== base.subject_code
                ? base.subject_name
                : primary.subject_name;

        const baseAverage = base ? base.average_final_score : null;
        const compareAverage = compare ? compare.average_final_score : null;
        let difference: number | null = null;
        let status: ComparisonStatus;

        if (baseAverage !== null && compareAverage !== null) {
            const rounded = Math.round((compareAverage - baseAverage) * 100) / 100;
            difference = rounded === 0 ? 0 : rounded;
            status = difference > 0 ? 'higher' : difference < 0 ? 'lower' : 'equal';
        } else if (compareAverage !== null) {
            status = 'compare_only';
        } else {
            status = 'base_only';
        }

        result.push({
            key,
            level: primary.level,
            level_label: primary.level_label,
            subject_code: primary.subject_code,
            subject_name: preferredName,
            subject_type: compare?.subject_type ?? base?.subject_type ?? null,
            base_exam_count: base ? base.exam_count : null,
            base_average: baseAverage,
            compare_exam_count: compare ? compare.exam_count : null,
            compare_average: compareAverage,
            difference,
            status,
        });
    }

    return result.sort((left, right) => (left.level - right.level) || compareSubjectIdentity(left, right));
}

export function summarizeComparison(rows: readonly FinalExamComparisonRow[]): ComparisonSummary {
    let higher = 0;
    let lower = 0;
    let equal = 0;
    let baseOnly = 0;
    let compareOnly = 0;

    for (const row of rows) {
        if (row.status === 'higher') higher++;
        else if (row.status === 'lower') lower++;
        else if (row.status === 'equal') equal++;
        else if (row.status === 'base_only') baseOnly++;
        else if (row.status === 'compare_only') compareOnly++;
    }

    return {
        total: rows.length,
        matched: higher + lower + equal,
        higher,
        lower,
        equal,
        baseOnly,
        compareOnly,
        singleTerm: baseOnly + compareOnly,
    };
}

export function filterComparisonRows(
    rows: readonly FinalExamComparisonRow[],
    filter: ComparisonFilter,
): FinalExamComparisonRow[] {
    switch (filter) {
        case 'all':
            return [...rows];
        case 'matched':
            return rows.filter((row) => row.status === 'higher' || row.status === 'lower' || row.status === 'equal');
        case 'higher':
            return rows.filter((row) => row.status === 'higher');
        case 'lower':
            return rows.filter((row) => row.status === 'lower');
        case 'equal':
            return rows.filter((row) => row.status === 'equal');
        case 'single_term':
            return rows.filter((row) => row.status === 'base_only' || row.status === 'compare_only');
    }
}

export function sortComparisonRows(
    rows: readonly FinalExamComparisonRow[],
    sort: SortState<ComparisonSortKey>,
): FinalExamComparisonRow[] {
    if (!sort) return [...rows];

    const factor = sort.direction === 'ascending' ? 1 : -1;

    return [...rows].sort((left, right) => {
        let primary = 0;

        switch (sort.key) {
            case 'subject':
                primary = factor * compareSubjectIdentity(left, right);
                break;
            case 'level':
                primary = factor * (left.level - right.level);
                break;
            case 'subject_type':
                primary = compareSubjectType(left.subject_type, right.subject_type, sort.direction);
                break;
            case 'base_exam_count':
                primary = compareNullableNumber(left.base_exam_count, right.base_exam_count, sort.direction)
                    || compareNullableNumber(left.compare_exam_count, right.compare_exam_count, sort.direction);
                break;
            case 'base_average':
                primary = compareNullableNumber(left.base_average, right.base_average, sort.direction);
                break;
            case 'compare_exam_count':
                primary = compareNullableNumber(left.compare_exam_count, right.compare_exam_count, sort.direction)
                    || compareNullableNumber(left.base_exam_count, right.base_exam_count, sort.direction);
                break;
            case 'compare_average':
                primary = compareNullableNumber(left.compare_average, right.compare_average, sort.direction);
                break;
            case 'difference':
                primary = compareNullableNumber(left.difference, right.difference, sort.direction);
                break;
        }

        return primary || (left.level - right.level) || compareSubjectIdentity(left, right);
    });
}
