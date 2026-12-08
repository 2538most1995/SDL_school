import { Dialog, DialogActions, DialogContent, DialogTitle } from '@mui/material';
import { ArrowDown, ArrowUp, ArrowsLeftRight, ChartBar, Equals } from '@phosphor-icons/react';
import { useQuery } from '@tanstack/react-query';
import { useId, useMemo, useState } from 'react';
import { Button, Field, Select, Spinner } from '../../components/MaterialUI';
import { QueryError } from '../../components/QueryState';
import { apiGet } from '../../lib/api';
import { useSelectedDistrictId } from '../../lib/districtSelection';
import {
    buildComparisonRows,
    defaultAverageSortDirection,
    defaultComparisonSortDirection,
    educationLevels,
    filterComparisonRows,
    pickDefaultComparisonTerms,
    sortAverageRows,
    sortComparisonRows,
    subjectTypeLabel,
    subjectTypes,
    summarizeComparison,
    termSortKey,
    toggleSortState,
    type AverageSortKey,
    type ComparisonFilter,
    type ComparisonSortKey,
    type FinalExamAverageReport,
    type FinalExamAverageRow,
    type FinalExamComparisonRow,
    type SortDirection,
    type SortState,
    type SubjectType,
} from './finalExamAveragesModel';

const title = 'คะแนนปลายภาคเฉลี่ยรายวิชา';

type ReportFilters = {
    initialTerm: string;
    initialTerms: string[];
    level: string;
    group: string;
    levelName: string;
    groupName: string;
};

const countFormatter = new Intl.NumberFormat('th-TH');
const scoreFormatter = new Intl.NumberFormat('th-TH', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

function finalExamAveragesQueryKey(
    district: string | null,
    term: string,
    subjectType: SubjectType | '',
    level: string,
    group: string,
) {
    return ['learning', 'scores', 'imported', 'final-averages', district, term, subjectType, level, group] as const;
}

function fetchFinalExamAverages(
    district: string | null,
    term: string,
    subjectType: SubjectType | '',
    level: string,
    group: string,
    signal?: AbortSignal,
) {
    const params = new URLSearchParams();
    if (term) params.set('term', term);
    if (subjectType) params.set('subject_type', subjectType);
    if (level) params.set('level', level);
    if (group) params.set('group', group);
    return apiGet<FinalExamAverageReport>(
        `/api/v1/learning/scores/imported/final-averages?${params}`,
        signal,
        { 'X-District-Id': district ?? '' },
    );
}

function sortAnnouncementText(label: string, direction: SortDirection, count: number): string {
    const orderText = direction === 'descending' ? 'จากมากไปน้อย' : 'จากน้อยไปมาก';
    return `เรียงตาม ${label} ${orderText} ${countFormatter.format(count)} รายการ`;
}

export function FinalExamAverages(props: ReportFilters) {
    const district = useSelectedDistrictId();

    return <FinalExamAveragesAction key={district ?? ''} district={district} {...props} />;
}

function FinalExamAveragesAction({ district, ...filters }: ReportFilters & { district: string | null }) {
    const [open, setOpen] = useState(false);

    return <>
        <Button
            type="button"
            size="small"
            appearance="outline"
            icon={<ChartBar size={18} weight="bold" aria-hidden="true" />}
            onClick={() => setOpen(true)}
        >
            {title}
        </Button>
        {open && <FinalExamAveragesDialog district={district} close={() => setOpen(false)} {...filters} />}
    </>;
}

function FinalExamAveragesDialog({
    district, initialTerm, initialTerms, level, group, groupName, close,
}: ReportFilters & { district: string | null; close: () => void }) {
    const dialogTitle = useId();
    const [term, setTerm] = useState(initialTerm);
    const [selectedLevel, setSelectedLevel] = useState(level);
    const [subjectType, setSubjectType] = useState<SubjectType | ''>('');
    const [comparing, setComparing] = useState(false);
    const [baseTerm, setBaseTerm] = useState('');
    const [compareTerm, setCompareTerm] = useState('');
    const [comparisonFilter, setComparisonFilter] = useState<ComparisonFilter>('all');
    const [averageSort, setAverageSort] = useState<SortState<AverageSortKey>>(null);
    const [comparisonSort, setComparisonSort] = useState<SortState<ComparisonSortKey>>(null);
    const [sortAnnouncement, setSortAnnouncement] = useState('');

    const report = useQuery({
        queryKey: finalExamAveragesQueryKey(district, term, subjectType, selectedLevel, group),
        queryFn: ({ signal }) => fetchFinalExamAverages(district, term, subjectType, selectedLevel, group, signal),
        enabled: !comparing,
        meta: { loadingIndicator: 'silent' },
        refetchOnWindowFocus: false,
        placeholderData: (previous) => previous,
    });

    const payload = report.data?.data;
    const selectedTerm = term || payload?.selected_term || '';
    const terms = useMemo(() => {
        const merged = Array.from(new Set([
            ...(payload?.terms ?? []),
            ...initialTerms,
            ...(term && term !== 'all' ? [term] : []),
            ...(baseTerm ? [baseTerm] : []),
            ...(compareTerm ? [compareTerm] : []),
        ].filter((value) => value && value !== 'all')));
        return merged.sort((left, right) => termSortKey(right) - termSortKey(left));
    }, [payload?.terms, initialTerms, term, baseTerm, compareTerm]);

    const defaultPair = useMemo(
        () => pickDefaultComparisonTerms(terms, selectedTerm),
        [terms, selectedTerm],
    );

    const effectiveBaseTerm = baseTerm && terms.includes(baseTerm)
        ? baseTerm
        : defaultPair?.baseTerm ?? '';
    const effectiveCompareTerm = compareTerm && terms.includes(compareTerm)
        ? compareTerm
        : defaultPair?.compareTerm ?? '';
    const canQueryComparison = comparing
        && Boolean(effectiveBaseTerm)
        && Boolean(effectiveCompareTerm)
        && effectiveBaseTerm !== effectiveCompareTerm;

    const baseReport = useQuery({
        queryKey: finalExamAveragesQueryKey(district, effectiveBaseTerm, subjectType, selectedLevel, group),
        queryFn: ({ signal }) => fetchFinalExamAverages(district, effectiveBaseTerm, subjectType, selectedLevel, group, signal),
        enabled: canQueryComparison,
        meta: { loadingIndicator: 'silent' },
        refetchOnWindowFocus: false,
        placeholderData: (previous) => previous,
    });

    const compareReport = useQuery({
        queryKey: finalExamAveragesQueryKey(district, effectiveCompareTerm, subjectType, selectedLevel, group),
        queryFn: ({ signal }) => fetchFinalExamAverages(district, effectiveCompareTerm, subjectType, selectedLevel, group, signal),
        enabled: canQueryComparison,
        meta: { loadingIndicator: 'silent' },
        refetchOnWindowFocus: false,
        placeholderData: (previous) => previous,
    });

    const showTerm = selectedTerm === 'all';
    const activeAverageSort = !showTerm && averageSort?.key === 'term' ? null : averageSort;

    const sortedAverageRows = useMemo(
        () => sortAverageRows(payload?.rows ?? [], activeAverageSort),
        [payload?.rows, activeAverageSort],
    );

    const comparisonRows = useMemo(() => {
        if (!canQueryComparison || !baseReport.data?.data || !compareReport.data?.data) return [];
        return buildComparisonRows(baseReport.data.data.rows, compareReport.data.data.rows);
    }, [canQueryComparison, baseReport.data, compareReport.data]);

    const comparisonSummary = useMemo(
        () => summarizeComparison(comparisonRows),
        [comparisonRows],
    );

    const visibleComparisonRows = useMemo(() => {
        const filtered = filterComparisonRows(comparisonRows, comparisonFilter);
        return sortComparisonRows(filtered, comparisonSort);
    }, [comparisonRows, comparisonFilter, comparisonSort]);

    const scope = groupName;
    const waitingNormal = !comparing && (report.isPending || report.isPlaceholderData);
    const waitingCompare = canQueryComparison && (
        baseReport.isPending
        || compareReport.isPending
        || baseReport.isPlaceholderData
        || compareReport.isPlaceholderData
    );
    const compareError = canQueryComparison && (baseReport.isError || compareReport.isError);
    const canCompare = terms.length >= 2;

    function handleToggleCompare() {
        if (!comparing) {
            const pair = pickDefaultComparisonTerms(terms, selectedTerm);
            if (!pair) return;
            setBaseTerm(pair.baseTerm);
            setCompareTerm(pair.compareTerm);
            setComparisonFilter('all');
            setSortAnnouncement('');
            setComparing(true);
            return;
        }
        setSortAnnouncement('');
        setComparing(false);
    }

    function handleSwapTerms() {
        if (!effectiveBaseTerm || !effectiveCompareTerm) return;
        setBaseTerm(effectiveCompareTerm);
        setCompareTerm(effectiveBaseTerm);
        setComparisonFilter('all');
    }

    function handleSortAverage(key: AverageSortKey, label: string) {
        const next = toggleSortState(activeAverageSort, key, defaultAverageSortDirection(key));
        setAverageSort(next);
        setSortAnnouncement(sortAnnouncementText(label, next.direction, sortedAverageRows.length));
    }

    function handleSortComparison(key: ComparisonSortKey, label: string) {
        const next = toggleSortState(comparisonSort, key, defaultComparisonSortDirection(key));
        setComparisonSort(next);
        setSortAnnouncement(sortAnnouncementText(label, next.direction, visibleComparisonRows.length));
    }

    return (
        <Dialog
            open
            onClose={close}
            fullWidth
            maxWidth={comparing ? 'lg' : 'md'}
            aria-labelledby={dialogTitle}
            slotProps={{
                paper: {
                    className: 'final-averages-dialog',
                    sx: {
                        m: { xs: 1.5, sm: 3.5 },
                        width: { xs: 'calc(100% - 24px)', sm: 'calc(100% - 56px)' },
                    },
                },
            }}
        >
            <DialogTitle id={dialogTitle}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <span>{title}</span>
                    <Button
                        type="button"
                        size="small"
                        appearance={comparing ? 'primary' : 'outline'}
                        icon={comparing
                            ? <ChartBar size={17} weight="bold" aria-hidden="true" />
                            : <ArrowsLeftRight size={17} weight="bold" aria-hidden="true" />}
                        disabled={!comparing && !canCompare}
                        title={!comparing && !canCompare ? 'ต้องมีข้อมูลอย่างน้อย 2 ภาคเรียนเพื่อเปรียบเทียบ' : undefined}
                        aria-pressed={comparing}
                        onClick={handleToggleCompare}
                    >
                        {comparing ? 'กลับไปดูรายภาคเรียน' : 'เปรียบเทียบผลการเรียน'}
                    </Button>
                </div>
            </DialogTitle>
            <DialogContent dividers>
                <p className="final-averages-subtitle text-sm leading-6">
                    {comparing
                        ? 'เปรียบเทียบคะแนนปลายภาคเฉลี่ยรายวิชาระหว่าง 2 ภาคเรียน เพื่อดูว่าภาคเรียนใดสูงกว่า ต่ำกว่า หรือเท่ากัน'
                        : 'เฉลี่ยจากคะแนนปลายภาคของผู้ลงทะเบียนเรียนปกติที่มีคะแนนสอบ (คลิกหัวคอลัมน์เพื่อเรียงลำดับ)'}
                </p>
                {scope && <p className="final-averages-scope mt-1 text-sm font-medium">{scope}</p>}

                {!comparing ? (
                    <div className="mb-4 mt-4 grid gap-3 sm:grid-cols-3">
                        <Field label="ภาคเรียน">
                            <Select value={selectedTerm} onChange={(_, option) => setTerm(option.value)} inputProps={{ 'aria-label': 'ภาคเรียน' }}>
                                {!selectedTerm && <option value="">ภาคเรียนล่าสุด</option>}
                                {terms.map((value) => <option key={value} value={value}>{value}</option>)}
                                <option value="all">ทุกภาคเรียน</option>
                            </Select>
                        </Field>
                        <Field label="ระดับชั้น">
                            <Select value={selectedLevel} onChange={(_, option) => setSelectedLevel(option.value)} inputProps={{ 'aria-label': 'ระดับชั้น' }}>
                                <option value="">ทุกระดับ</option>
                                {educationLevels.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                            </Select>
                        </Field>
                        <Field label="ประเภทวิชา">
                            <Select value={subjectType} onChange={(_, option) => setSubjectType(option.value as SubjectType | '')} inputProps={{ 'aria-label': 'ประเภทวิชา' }}>
                                <option value="">ทุกประเภท</option>
                                {Object.entries(subjectTypes).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                            </Select>
                        </Field>
                    </div>
                ) : (
                    <div className="mb-4 mt-4 grid gap-3 lg:grid-cols-[minmax(0,1.45fr)_minmax(0,1fr)]">
                        <div className="grid items-end gap-2 sm:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)]">
                            <Field label="ภาคเรียนตั้งต้น">
                                <Select
                                    value={effectiveBaseTerm}
                                    onChange={(_, option) => {
                                        setBaseTerm(option.value);
                                        setComparisonFilter('all');
                                    }}
                                    inputProps={{ 'aria-label': 'ภาคเรียนตั้งต้น' }}
                                >
                                    {terms.map((value) => <option key={value} value={value}>{value}</option>)}
                                </Select>
                            </Field>
                            <div className="flex justify-center sm:pb-0.5">
                                <Button
                                    type="button"
                                    size="small"
                                    appearance="outline"
                                    icon={<ArrowsLeftRight size={18} weight="bold" aria-hidden="true" />}
                                    aria-label="สลับภาคเรียน"
                                    title="สลับภาคเรียน"
                                    disabled={!effectiveBaseTerm || !effectiveCompareTerm || effectiveBaseTerm === effectiveCompareTerm}
                                    onClick={handleSwapTerms}
                                />
                            </div>
                            <Field label="เทียบกับภาคเรียน">
                                <Select
                                    value={effectiveCompareTerm}
                                    onChange={(_, option) => {
                                        setCompareTerm(option.value);
                                        setComparisonFilter('all');
                                    }}
                                    inputProps={{ 'aria-label': 'เทียบกับภาคเรียน' }}
                                >
                                    {terms.map((value) => <option key={value} value={value}>{value}</option>)}
                                </Select>
                            </Field>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Field label="ระดับชั้น">
                                <Select
                                    value={selectedLevel}
                                    onChange={(_, option) => {
                                        setSelectedLevel(option.value);
                                        setComparisonFilter('all');
                                    }}
                                    inputProps={{ 'aria-label': 'ระดับชั้น' }}
                                >
                                    <option value="">ทุกระดับ</option>
                                    {educationLevels.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                                </Select>
                            </Field>
                            <Field label="ประเภทวิชา">
                                <Select
                                    value={subjectType}
                                    onChange={(_, option) => {
                                        setSubjectType(option.value as SubjectType | '');
                                        setComparisonFilter('all');
                                    }}
                                    inputProps={{ 'aria-label': 'ประเภทวิชา' }}
                                >
                                    <option value="">ทุกประเภท</option>
                                    {Object.entries(subjectTypes).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                </Select>
                            </Field>
                        </div>
                    </div>
                )}

                <p className="sr-only" role="status">{sortAnnouncement}</p>

                {!comparing && (
                    <>
                        {waitingNormal && <Spinner size="tiny" label="กำลังโหลดคะแนนเฉลี่ย" className="motion-reduce:[&_.MuiCircularProgress-root]:hidden" />}
                        {report.isError && <QueryError message="ไม่สามารถโหลดคะแนนเฉลี่ยรายวิชาได้" onRetry={() => report.refetch()} />}
                        {!waitingNormal && !report.isError && payload && (
                            sortedAverageRows.length
                                ? (
                                    <FinalExamAveragesTable
                                        rows={sortedAverageRows}
                                        showTerm={showTerm}
                                        sort={activeAverageSort}
                                        onSort={handleSortAverage}
                                    />
                                )
                                : <p className="final-averages-empty rounded-lg border px-4 py-5 text-center text-sm" role="status">ไม่พบคะแนนสอบปลายภาคตามตัวกรองที่เลือก</p>
                        )}
                    </>
                )}

                {comparing && (
                    <>
                        {!canCompare && (
                            <p className="final-averages-empty rounded-lg border px-4 py-5 text-center text-sm" role="status">
                                ต้องมีข้อมูลคะแนนสอบอย่างน้อย 2 ภาคเรียนจึงจะเปรียบเทียบได้
                            </p>
                        )}
                        {canCompare && effectiveBaseTerm === effectiveCompareTerm && (
                            <p className="final-averages-empty rounded-lg border px-4 py-5 text-center text-sm" role="status">
                                กรุณาเลือกภาคเรียนที่แตกต่างกันเพื่อเปรียบเทียบผลการเรียน
                            </p>
                        )}
                        {waitingCompare && <Spinner size="tiny" label="กำลังเปรียบเทียบคะแนนเฉลี่ยระหว่างภาคเรียน" className="motion-reduce:[&_.MuiCircularProgress-root]:hidden" />}
                        {compareError && (
                            <QueryError
                                message="ไม่สามารถโหลดข้อมูลเพื่อเปรียบเทียบภาคเรียนได้"
                                onRetry={() => {
                                    if (baseReport.isError) baseReport.refetch();
                                    if (compareReport.isError) compareReport.refetch();
                                }}
                            />
                        )}
                        {canQueryComparison && !waitingCompare && !compareError && baseReport.data?.data && compareReport.data?.data && (
                            comparisonRows.length
                                ? (
                                    <>
                                        <ComparisonSummaryBar
                                            baseTerm={effectiveBaseTerm}
                                            compareTerm={effectiveCompareTerm}
                                            summary={comparisonSummary}
                                            activeFilter={comparisonFilter}
                                            onSelectFilter={setComparisonFilter}
                                        />
                                        {visibleComparisonRows.length
                                            ? (
                                                <FinalExamComparisonTable
                                                    rows={visibleComparisonRows}
                                                    baseTerm={effectiveBaseTerm}
                                                    compareTerm={effectiveCompareTerm}
                                                    sort={comparisonSort}
                                                    onSort={handleSortComparison}
                                                />
                                            )
                                            : (
                                                <p className="final-averages-empty rounded-lg border px-4 py-5 text-center text-sm" role="status">
                                                    ไม่พบรายวิชาในกลุ่มสถานะที่เลือก
                                                </p>
                                            )}
                                    </>
                                )
                                : (
                                    <p className="final-averages-empty rounded-lg border px-4 py-5 text-center text-sm" role="status">
                                        ไม่พบคะแนนสอบปลายภาคในภาคเรียน {effectiveBaseTerm} และ {effectiveCompareTerm} ตามตัวกรองที่เลือก
                                    </p>
                                )
                        )}
                    </>
                )}
            </DialogContent>
            <DialogActions>
                <Button onClick={close}>ปิด</Button>
            </DialogActions>
        </Dialog>
    );
}

function SortDirectionGlyph() {
    return (
        <svg
            className="final-averages-sort-icon"
            width="14"
            height="14"
            viewBox="0 0 14 14"
            fill="none"
            aria-hidden="true"
        >
            <path className="sort-up" d="M7 2.25L10.25 5.75H3.75L7 2.25Z" fill="currentColor" />
            <path className="sort-down" d="M7 11.75L3.75 8.25H10.25L7 11.75Z" fill="currentColor" />
        </svg>
    );
}

function SortableHeader<K extends string>({
    columnKey,
    label,
    sort,
    onSort,
    align = 'left',
    className = '',
}: {
    columnKey: K;
    label: string;
    sort: SortState<K>;
    onSort: (key: K, label: string) => void;
    align?: 'left' | 'right';
    className?: string;
}) {
    const direction = sort?.key === columnKey ? sort.direction : undefined;

    return (
        <th
            scope="col"
            aria-sort={direction}
            className={`final-averages-th-sortable p-0 ${className}`}
        >
            <button
                type="button"
                aria-description="เรียงลำดับได้"
                className={`final-averages-sort-btn ${align === 'right' ? 'is-right' : 'is-left'}`}
                onClick={() => onSort(columnKey, label)}
            >
                <span className="final-averages-sort-label">{label}</span>
                <SortDirectionGlyph />
            </button>
        </th>
    );
}

function FinalExamAveragesTable({
    rows,
    showTerm,
    sort,
    onSort,
}: {
    rows: FinalExamAverageRow[];
    showTerm: boolean;
    sort: SortState<AverageSortKey>;
    onSort: (key: AverageSortKey, label: string) => void;
}) {
    const captionId = useId();

    return (
        <div
            role="region"
            aria-labelledby={captionId}
            tabIndex={0}
            className="final-averages-table-wrap overflow-auto rounded-xl border"
        >
            <table className="final-averages-table w-full table-fixed text-sm md:table-auto">
                <caption id={captionId} className="sr-only">{title}</caption>
                <thead className="final-averages-thead">
                    <tr>
                        {showTerm && (
                            <SortableHeader
                                columnKey="term"
                                label="ภาคเรียน"
                                sort={sort}
                                onSort={onSort}
                                className="hidden md:table-cell"
                            />
                        )}
                        <SortableHeader
                            columnKey="subject"
                            label="รายวิชา"
                            sort={sort}
                            onSort={onSort}
                        />
                        <SortableHeader
                            columnKey="level"
                            label="ระดับ"
                            sort={sort}
                            onSort={onSort}
                            className="hidden md:table-cell"
                        />
                        <SortableHeader
                            columnKey="subject_type"
                            label="ประเภทวิชา"
                            sort={sort}
                            onSort={onSort}
                            className="hidden md:table-cell"
                        />
                        <SortableHeader
                            columnKey="exam_count"
                            label="ผู้มีคะแนนสอบ"
                            sort={sort}
                            onSort={onSort}
                            align="right"
                            className="w-24 md:w-auto"
                        />
                        <SortableHeader
                            columnKey="average_final_score"
                            label="เฉลี่ย"
                            sort={sort}
                            onSort={onSort}
                            align="right"
                            className="w-20 md:w-auto"
                        />
                    </tr>
                </thead>
                <tbody className="final-averages-tbody">
                    {rows.map((row) => {
                        const typeLabel = subjectTypeLabel(row.subject_type);
                        return (
                            <tr key={`${row.term}|${row.level}|${row.subject_code}`} className="final-averages-row">
                                {showTerm && <td className="hidden whitespace-nowrap px-3 py-2.5 md:table-cell">{row.term}</td>}
                                <th scope="row" className="final-averages-subject-cell break-words px-3 py-2.5 text-left font-semibold">
                                    <span className="final-averages-muted block text-xs">{row.subject_code}</span>
                                    {row.subject_name !== row.subject_code && <span className="block">{row.subject_name}</span>}
                                    <span className="final-averages-muted mt-1 block text-xs font-normal leading-relaxed md:hidden">
                                        {showTerm && `${row.term} · `}{row.level_label} · {typeLabel}
                                    </span>
                                </th>
                                <td className="hidden px-3 py-2.5 md:table-cell">{row.level_label}</td>
                                <td className="hidden px-3 py-2.5 md:table-cell">{typeLabel}</td>
                                <td className="px-2 py-2.5 text-right tabular-nums md:px-3">{countFormatter.format(row.exam_count)}</td>
                                <td className="final-averages-score-cell px-2 py-2.5 text-right font-bold tabular-nums md:px-3">{scoreFormatter.format(row.average_final_score)}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function ComparisonSummaryBar({
    baseTerm,
    compareTerm,
    summary,
    activeFilter,
    onSelectFilter,
}: {
    baseTerm: string;
    compareTerm: string;
    summary: ReturnType<typeof summarizeComparison>;
    activeFilter: ComparisonFilter;
    onSelectFilter: (filter: ComparisonFilter) => void;
}) {
    const chips: Array<{
        key: ComparisonFilter;
        label: string;
        count: number;
        tone: 'neutral' | 'higher' | 'lower' | 'equal' | 'single';
    }> = [
        { key: 'all', label: 'ทั้งหมด', count: summary.total, tone: 'neutral' },
        { key: 'higher', label: `${compareTerm} สูงกว่า`, count: summary.higher, tone: 'higher' },
        { key: 'lower', label: `${compareTerm} ต่ำกว่า`, count: summary.lower, tone: 'lower' },
        { key: 'equal', label: 'เท่ากัน', count: summary.equal, tone: 'equal' },
    ];

    if (summary.singleTerm > 0) {
        chips.push({ key: 'single_term', label: 'มีเฉพาะภาคเดียว', count: summary.singleTerm, tone: 'single' });
    }

    return (
        <div className="final-averages-compare-summary mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border px-3 py-2.5">
            <div className="final-averages-compare-heading text-xs font-semibold">
                เทียบ {baseTerm} → {compareTerm} · เทียบได้ทั้ง 2 ภาค {countFormatter.format(summary.matched)} วิชา
            </div>
            <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="กรองตามผลเปรียบเทียบ">
                {chips.map((chip) => {
                    const active = activeFilter === chip.key;
                    return (
                        <button
                            key={chip.key}
                            type="button"
                            aria-pressed={active}
                            className={`final-averages-filter-chip is-${chip.tone} ${active ? 'is-active' : ''}`}
                            onClick={() => onSelectFilter(chip.key)}
                        >
                            {chip.tone === 'higher' && <ArrowUp size={12} weight="bold" aria-hidden="true" />}
                            {chip.tone === 'lower' && <ArrowDown size={12} weight="bold" aria-hidden="true" />}
                            {chip.tone === 'equal' && <Equals size={12} weight="bold" aria-hidden="true" />}
                            <span>{chip.label}</span>
                            <span className="tabular-nums font-bold">{countFormatter.format(chip.count)}</span>
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

function FinalExamComparisonTable({
    rows,
    baseTerm,
    compareTerm,
    sort,
    onSort,
}: {
    rows: FinalExamComparisonRow[];
    baseTerm: string;
    compareTerm: string;
    sort: SortState<ComparisonSortKey>;
    onSort: (key: ComparisonSortKey, label: string) => void;
}) {
    const captionId = useId();

    return (
        <div
            role="region"
            aria-labelledby={captionId}
            tabIndex={0}
            className="final-averages-table-wrap overflow-auto rounded-xl border"
        >
            <table className="final-averages-table final-averages-compare-table w-full text-sm">
                <caption id={captionId} className="sr-only">
                    เปรียบเทียบคะแนนปลายภาคเฉลี่ยรายวิชา ภาคเรียน {baseTerm} กับ {compareTerm}
                </caption>
                <thead className="final-averages-thead">
                    <tr>
                        <SortableHeader
                            columnKey="subject"
                            label="รายวิชา"
                            sort={sort}
                            onSort={onSort}
                        />
                        <SortableHeader
                            columnKey="level"
                            label="ระดับ"
                            sort={sort}
                            onSort={onSort}
                            className="hidden lg:table-cell"
                        />
                        <SortableHeader
                            columnKey="subject_type"
                            label="ประเภทวิชา"
                            sort={sort}
                            onSort={onSort}
                            className="hidden lg:table-cell"
                        />
                        <SortableHeader
                            columnKey="base_exam_count"
                            label={`ผู้สอบ ${baseTerm}`}
                            sort={sort}
                            onSort={onSort}
                            align="right"
                        />
                        <SortableHeader
                            columnKey="base_average"
                            label={`เฉลี่ย ${baseTerm}`}
                            sort={sort}
                            onSort={onSort}
                            align="right"
                        />
                        <SortableHeader
                            columnKey="compare_exam_count"
                            label={`ผู้สอบ ${compareTerm}`}
                            sort={sort}
                            onSort={onSort}
                            align="right"
                        />
                        <SortableHeader
                            columnKey="compare_average"
                            label={`เฉลี่ย ${compareTerm}`}
                            sort={sort}
                            onSort={onSort}
                            align="right"
                        />
                        <SortableHeader
                            columnKey="difference"
                            label="ผลเปรียบเทียบ"
                            sort={sort}
                            onSort={onSort}
                            align="right"
                        />
                    </tr>
                </thead>
                <tbody className="final-averages-tbody">
                    {rows.map((row) => {
                        const typeLabel = subjectTypeLabel(row.subject_type);
                        return (
                            <tr key={row.key} className="final-averages-row">
                                <th scope="row" className="final-averages-subject-cell break-words px-3 py-2.5 text-left font-semibold">
                                    <span className="final-averages-muted block text-xs">{row.subject_code}</span>
                                    {row.subject_name !== row.subject_code && <span className="block">{row.subject_name}</span>}
                                    <span className="final-averages-muted mt-1 block text-xs font-normal leading-relaxed lg:hidden">
                                        {row.level_label} · {typeLabel}
                                    </span>
                                </th>
                                <td className="hidden whitespace-nowrap px-3 py-2.5 lg:table-cell">{row.level_label}</td>
                                <td className="hidden whitespace-nowrap px-3 py-2.5 lg:table-cell">{typeLabel}</td>
                                <td className="whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums md:px-3">
                                    {row.base_exam_count !== null
                                        ? countFormatter.format(row.base_exam_count)
                                        : <span className="final-averages-muted">—</span>}
                                </td>
                                <td className="whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums md:px-3">
                                    {row.base_average !== null
                                        ? <span className="font-semibold">{scoreFormatter.format(row.base_average)}</span>
                                        : <span className="final-averages-muted">—</span>}
                                </td>
                                <td className="whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums md:px-3">
                                    {row.compare_exam_count !== null
                                        ? countFormatter.format(row.compare_exam_count)
                                        : <span className="final-averages-muted">—</span>}
                                </td>
                                <td className="whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums md:px-3">
                                    {row.compare_average !== null
                                        ? <span className="final-averages-score-cell font-bold">{scoreFormatter.format(row.compare_average)}</span>
                                        : <span className="final-averages-muted">—</span>}
                                </td>
                                <td className="whitespace-nowrap px-2.5 py-2.5 text-right md:px-3">
                                    <ComparisonDeltaCell row={row} baseTerm={baseTerm} compareTerm={compareTerm} />
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}

function ComparisonDeltaCell({
    row,
    baseTerm,
    compareTerm,
}: {
    row: FinalExamComparisonRow;
    baseTerm: string;
    compareTerm: string;
}) {
    if (row.status === 'higher' && row.difference !== null) {
        return (
            <div className="inline-flex flex-col items-end gap-1">
                <span className="final-averages-delta is-higher font-bold tabular-nums">
                    +{scoreFormatter.format(row.difference)}
                </span>
                <span className="final-averages-badge is-higher">
                    <ArrowUp size={12} weight="bold" aria-hidden="true" />
                    {compareTerm} สูงกว่า
                </span>
            </div>
        );
    }

    if (row.status === 'lower' && row.difference !== null) {
        return (
            <div className="inline-flex flex-col items-end gap-1">
                <span className="final-averages-delta is-lower font-bold tabular-nums">
                    -{scoreFormatter.format(Math.abs(row.difference))}
                </span>
                <span className="final-averages-badge is-lower">
                    <ArrowDown size={12} weight="bold" aria-hidden="true" />
                    {compareTerm} ต่ำกว่า
                </span>
            </div>
        );
    }

    if (row.status === 'equal') {
        return (
            <div className="inline-flex flex-col items-end gap-1">
                <span className="final-averages-delta is-equal font-semibold tabular-nums">0.00</span>
                <span className="final-averages-badge is-equal">
                    <Equals size={12} weight="bold" aria-hidden="true" />
                    เท่ากัน
                </span>
            </div>
        );
    }

    return (
        <span className="final-averages-badge is-single">
            มีเฉพาะ {row.status === 'base_only' ? baseTerm : compareTerm}
        </span>
    );
}
