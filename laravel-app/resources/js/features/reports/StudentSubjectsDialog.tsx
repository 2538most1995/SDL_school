import { useDataLoading } from '../../hooks/useDataLoading';
import { ExcelFileIcon } from '../../components/FileTypeIcon';
import { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
    ArrowsClockwise,
    BookOpenText,
    Books,
    CheckCircle,
    ClockCounterClockwise,
    GraduationCap,
    MagnifyingGlass,
    Sparkle,
    X,
} from '@phosphor-icons/react';
import { StatusBadge } from '../../components/StatusBadge';
import { QueryError, QuerySkeleton } from '../../components/QueryState';
import { getFeatureDataWithDemo } from '../api';
import { useSelectedDistrictId } from '../../lib/districtSelection';
import { showErrorAlert } from '../../lib/feedback';
import {
    buildStudentSubjectsExcelSheets,
    buildStudentSubjectsPath,
    classifySubjectItem,
    compareAcademicTermsDesc,
    formatCreditNumber,
    kpchCategoryLabel,
    resolveKpchData,
    subjectStatusLabel,
    summarizeStudentSubjects,
    summarizeVisibleSubjects,
    type StudentSubjectsResponse,
    type SubjectItem,
    type SubjectTypeFilter,
    type SubjectViewTab,
} from './studentSubjects';

export type { StudentSubjectsResponse, SubjectItem };

function progressPercent(earned: number, required: number): number {
    if (required <= 0) return earned > 0 ? 100 : 0;
    return Math.min(100, Math.max(0, Math.round((earned / required) * 100)));
}

function gradeBadgeClassName(item: SubjectItem): string {
    const info = classifySubjectItem(item);
    if (info.isPending) {
        return 'border-slate-200 bg-slate-50 text-slate-400';
    }
    if (info.isFailed) {
        return 'border-rose-200 bg-rose-50 text-rose-800';
    }
    if (info.numericGrade !== null) {
        if (info.numericGrade >= 3) return 'border-emerald-200 bg-emerald-50 text-emerald-800';
        if (info.numericGrade >= 2) return 'border-teal-200 bg-teal-50 text-teal-800';
        return 'border-sky-200 bg-sky-50 text-sky-800';
    }
    return 'border-emerald-200 bg-emerald-50 text-emerald-800';
}

export function StudentSubjectsDialog({
    isOpen,
    onClose,
    studentCode,
    studentName,
    term = '',
    initialFilter = 'all',
    level = '',
    group = '',
    reportSource = '',
}: {
    isOpen: boolean;
    onClose: () => void;
    studentCode: string;
    studentName: string;
    term?: string;
    initialFilter?: 'all' | 'transferred';
    level?: string;
    group?: string;
    reportSource?: string;
}) {
    const district = useSelectedDistrictId();
    const [activeTab, setActiveTab] = useState<SubjectViewTab>(initialFilter === 'transferred' ? 'transferred' : 'all');
    const [typeFilter, setTypeFilter] = useState<SubjectTypeFilter>('all');
    const [searchTerm, setSearchTerm] = useState('');
    const [selectedTerm, setSelectedTerm] = useState<string>('');
    const [isExporting, setIsExporting] = useState(false);
    useDataLoading(isExporting);

    useEffect(() => {
        if (isOpen) {
            setActiveTab(initialFilter === 'transferred' ? 'transferred' : 'all');
            setTypeFilter('all');
            setSelectedTerm('');
            setSearchTerm('');
        }
    }, [isOpen, initialFilter, studentCode, level]);

    useEffect(() => {
        if (!isOpen) return;
        const previousOverflow = document.body.style.overflow;
        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') onClose();
        };
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', handleKeyDown);
        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [isOpen, onClose]);

    const queryKey = ['student-subjects', district, studentCode, level];

    const { data, isPending, isError, refetch } = useQuery({
        queryKey,
        enabled: isOpen && Boolean(studentCode),
        queryFn: ({ signal }) => {
            const url = buildStudentSubjectsPath(studentCode, level);
            return getFeatureDataWithDemo<StudentSubjectsResponse>(
                url,
                {
                    student: { code: studentCode, name: studentName, level, group },
                    items: [],
                    summary: { subject_count: 0, total_credits: 0, transferred_subjects: 0, passed_subjects: 0 },
                    kpch: {
                        items: [],
                        summary: {
                            total_hours: 0,
                            target_hours: 200,
                            progress_percent: 0,
                            remaining_hours: 200,
                            activity_count: 0,
                            is_complete: false,
                        },
                    },
                },
                signal,
            );
        },
    });

    const responseData = data?.data;
    const rawItems = responseData?.items ?? [];

    const resolvedName = responseData?.student?.full_name || responseData?.student?.name || studentName || 'ไม่พบชื่อนักศึกษา';
    const resolvedLevel = typeof responseData?.student?.level === 'object' && responseData?.student?.level !== null
        ? responseData.student.level.label
        : (responseData?.student?.level || level);
    const resolvedGroup = typeof responseData?.student?.group === 'object' && responseData?.student?.group !== null
        ? (responseData.student.group.name || responseData.student.group.code)
        : (responseData?.student?.group || group);

    const availableTerms = useMemo(() => {
        const set = new Set<string>();
        rawItems.forEach((item) => {
            if (item.term) set.add(item.term);
        });
        return Array.from(set).sort(compareAcademicTermsDesc);
    }, [rawItems]);

    const summary = useMemo(
        () => summarizeStudentSubjects(rawItems, responseData?.student?.level ?? level, responseData?.summary),
        [rawItems, responseData?.student?.level, level, responseData?.summary],
    );

    const kpch = useMemo(() => resolveKpchData(responseData), [responseData]);

    const tabAndTermItems = useMemo(() => {
        let items = rawItems;

        if (selectedTerm) {
            items = items.filter((item) => item.term === selectedTerm);
        }

        if (activeTab === 'graded') {
            items = items.filter((item) => classifySubjectItem(item).isGraded);
        } else if (activeTab === 'pending') {
            items = items.filter((item) => classifySubjectItem(item).isPending);
        } else if (activeTab === 'transferred') {
            items = items.filter((item) => classifySubjectItem(item).isTransferred);
        }

        return items;
    }, [rawItems, selectedTerm, activeTab]);

    const tabTypeCounts = useMemo(() => summarizeVisibleSubjects(tabAndTermItems), [tabAndTermItems]);

    const filteredItems = useMemo(() => {
        let items = tabAndTermItems;

        if (typeFilter === 'compulsory') {
            items = items.filter((item) => classifySubjectItem(item).isCompulsory);
        } else if (typeFilter === 'elective') {
            items = items.filter((item) => !classifySubjectItem(item).isCompulsory);
        }

        if (searchTerm.trim()) {
            const q = searchTerm.toLowerCase();
            items = items.filter(
                (item) =>
                    item.code.toLowerCase().includes(q) ||
                    item.name.toLowerCase().includes(q) ||
                    (item.term && item.term.toLowerCase().includes(q)) ||
                    (item.grade && String(item.grade).toLowerCase().includes(q)),
            );
        }

        return items;
    }, [tabAndTermItems, typeFilter, searchTerm]);

    const visibleSummary = useMemo(() => summarizeVisibleSubjects(filteredItems), [filteredItems]);

    const allCreditsComplete = summary.requiredCredits > 0
        && summary.earnedCredits >= summary.requiredCredits
        && summary.compulsoryEarned >= summary.compulsoryRequired
        && summary.electiveEarned >= summary.electiveRequired;
    const compulsoryComplete = summary.compulsoryRequired > 0 && summary.compulsoryEarned >= summary.compulsoryRequired;
    const electiveComplete = summary.electiveRequired > 0 && summary.electiveEarned >= summary.electiveRequired;

    const exportExcel = async () => {
        if ((filteredItems.length === 0 && kpch.items.length === 0) || isExporting) return;
        setIsExporting(true);
        try {
            const { downloadExcel } = await import('../../lib/excel');
            const sheets = buildStudentSubjectsExcelSheets({
                studentCode,
                studentName: resolvedName,
                levelLabel: resolvedLevel,
                groupLabel: resolvedGroup,
                filteredItems,
                summary,
                kpch,
            });
            const cleanName = (resolvedName || studentCode).replace(/[/\\?%*:|"<>]/g, '-');
            downloadExcel(`รายวิชา-${cleanName}-ภาคเรียน-${selectedTerm || 'all'}`, sheets);
        } catch (error) {
            showErrorAlert(error instanceof Error ? error.message : 'ไม่สามารถส่งออก Excel ได้');
        } finally {
            setIsExporting(false);
        }
    };

    if (!isOpen) return null;

    return (
        <div
            className="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 p-3 backdrop-blur-[2px] sm:p-4"
            role="presentation"
            onMouseDown={(e) => {
                if (e.target === e.currentTarget) onClose();
            }}
        >
            <section
                role="dialog"
                aria-modal="true"
                aria-labelledby="student-subjects-dialog-title"
                className="max-h-[calc(100dvh-1.5rem)] w-full max-w-6xl overflow-y-auto rounded-[24px] border border-white/70 bg-white shadow-[0_30px_100px_rgb(2_6_23_/_0.35)] sm:max-h-[calc(100dvh-2rem)]"
            >
                <header className="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 bg-white/95 px-5 py-4 backdrop-blur sm:px-7">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="inline-flex items-center gap-1 rounded-lg bg-brand-50 px-2.5 py-1 text-xs font-bold text-brand-700">
                                <GraduationCap size={15} weight="bold" />
                                รายวิชา ผลการเรียน และ กพช.
                            </span>
                            {resolvedLevel && (
                                <span className="inline-flex rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-700">
                                    {resolvedLevel}
                                </span>
                            )}
                            {summary.gpax !== null && (
                                <span className="inline-flex rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-black tabular-nums text-emerald-800">
                                    GPAX {summary.gpax.toFixed(2)}
                                </span>
                            )}
                            {term && (
                                <span className="text-xs font-semibold text-slate-500">
                                    ภาคเรียนรายงาน {term}
                                </span>
                            )}
                        </div>
                        <h2 id="student-subjects-dialog-title" className="mt-1 truncate text-xl font-black text-slate-950">
                            {resolvedName}
                        </h2>
                        <p className="mt-0.5 font-mono text-xs font-bold text-slate-500">
                            รหัสนักศึกษา: {studentCode} {resolvedGroup ? `· กลุ่ม: ${resolvedGroup}` : ''}
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={() => void exportExcel()}
                            disabled={isExporting || (filteredItems.length === 0 && kpch.items.length === 0)}
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-brand-700 bg-white px-3.5 text-sm font-bold text-brand-800 transition hover:bg-brand-50 disabled:cursor-not-allowed disabled:border-slate-200 disabled:text-slate-400"
                        >
                            <ExcelFileIcon size={18} />
                            {isExporting ? 'กำลังส่งออก...' : 'ส่งออก Excel'}
                        </button>
                        <button
                            type="button"
                            onClick={onClose}
                            className="grid size-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-slate-600 transition hover:bg-slate-100"
                            aria-label="ปิดหน้าต่าง"
                        >
                            <X size={20} weight="bold" />
                        </button>
                    </div>
                </header>

                <div className="p-5 sm:p-7">
                    {/* Cumulative Credits (Compulsory / Elective) & KPCH Progress Cards */}
                    <div className="mb-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="สรุปหน่วยกิตที่เรียนไปแล้วและ กพช.">
                        {/* 1. Total Earned Credits */}
                        <div className="rounded-2xl border border-brand-200 bg-brand-50/60 p-4">
                            <div className="flex items-center justify-between gap-2">
                                <p className="inline-flex items-center gap-1.5 text-xs font-bold text-brand-800">
                                    <BookOpenText size={15} weight="duotone" />
                                    หน่วยกิตที่เรียนไปแล้ว
                                </p>
                                {summary.requiredCredits > 0 && (
                                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                                        allCreditsComplete
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-white text-brand-800'
                                    }`}>
                                        {allCreditsComplete ? 'ครบตามเกณฑ์' : `ขาด ${formatCreditNumber(summary.remainingCredits)} นก.`}
                                    </span>
                                )}
                            </div>
                            <p className="mt-1.5 text-2xl font-black tabular-nums text-brand-950">
                                {formatCreditNumber(summary.earnedCredits)}
                                {summary.requiredCredits > 0 && (
                                    <span className="ml-1 text-sm font-bold text-brand-700">
                                        / {formatCreditNumber(summary.requiredCredits)} นก.
                                    </span>
                                )}
                            </p>
                            {summary.requiredCredits > 0 && (
                                <div className="mt-2 flex h-1.5 overflow-hidden rounded-full bg-brand-100" aria-hidden="true">
                                    <div
                                        className={`h-full transition-all ${allCreditsComplete ? 'bg-emerald-600' : 'bg-brand-600'}`}
                                        style={{ width: `${progressPercent(summary.earnedCredits, summary.requiredCredits)}%` }}
                                    />
                                    {summary.pendingCredits > 0 && (
                                        <div
                                            className="h-full bg-indigo-400/80 transition-all"
                                            style={{ width: `${Math.max(0, progressPercent(summary.projectedCredits, summary.requiredCredits) - progressPercent(summary.earnedCredits, summary.requiredCredits))}%` }}
                                        />
                                    )}
                                </div>
                            )}
                            <p className="mt-2 text-[11px] font-semibold text-slate-600">
                                ผ่านแล้ว {summary.passedCount.toLocaleString('th-TH')} วิชา · ได้เกรดแล้ว {summary.gradedCount.toLocaleString('th-TH')} รายการ
                            </p>
                            {summary.pendingCredits > 0 && (
                                <p className="mt-0.5 text-[11px] font-bold tabular-nums text-indigo-800">
                                    +รอผล {formatCreditNumber(summary.pendingCredits)} นก. → รวม {formatCreditNumber(summary.projectedCredits)}{summary.requiredCredits > 0 ? `/${formatCreditNumber(summary.requiredCredits)}` : ''} นก.
                                </p>
                            )}
                        </div>

                        {/* 2. Compulsory Credits */}
                        <div className="rounded-2xl border border-sky-200 bg-sky-50/60 p-4">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-xs font-bold text-sky-800">วิชาบังคับ (ผ่านแล้ว)</p>
                                {summary.compulsoryRequired > 0 && (
                                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                                        compulsoryComplete
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-white text-sky-800'
                                    }`}>
                                        {compulsoryComplete ? 'ครบเกณฑ์' : `ขาด ${formatCreditNumber(summary.compulsoryRemaining)} นก.`}
                                    </span>
                                )}
                            </div>
                            <p className="mt-1.5 text-2xl font-black tabular-nums text-sky-950">
                                {formatCreditNumber(summary.compulsoryEarned)}
                                {summary.compulsoryRequired > 0 && (
                                    <span className="ml-1 text-sm font-bold text-sky-700">
                                        / {formatCreditNumber(summary.compulsoryRequired)} นก.
                                    </span>
                                )}
                            </p>
                            {summary.compulsoryRequired > 0 && (
                                <div className="mt-2 flex h-1.5 overflow-hidden rounded-full bg-sky-100" aria-hidden="true">
                                    <div
                                        className={`h-full transition-all ${compulsoryComplete ? 'bg-emerald-600' : 'bg-sky-600'}`}
                                        style={{ width: `${progressPercent(summary.compulsoryEarned, summary.compulsoryRequired)}%` }}
                                    />
                                    {summary.compulsoryPending > 0 && (
                                        <div
                                            className="h-full bg-sky-400/70 transition-all"
                                            style={{ width: `${Math.max(0, progressPercent(summary.compulsoryProjected, summary.compulsoryRequired) - progressPercent(summary.compulsoryEarned, summary.compulsoryRequired))}%` }}
                                        />
                                    )}
                                </div>
                            )}
                            <p className="mt-2 text-[11px] font-semibold text-slate-600">
                                ผ่านแล้ว {summary.compulsoryPassedCount.toLocaleString('th-TH')} วิชาบังคับ
                            </p>
                            {summary.compulsoryPending > 0 && (
                                <p className="mt-0.5 text-[11px] font-bold tabular-nums text-sky-800">
                                    +รอผล {formatCreditNumber(summary.compulsoryPending)} นก. → รวม {formatCreditNumber(summary.compulsoryProjected)}{summary.compulsoryRequired > 0 ? `/${formatCreditNumber(summary.compulsoryRequired)}` : ''} นก.
                                </p>
                            )}
                        </div>

                        {/* 3. Elective Credits */}
                        <div className="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-xs font-bold text-amber-800">วิชาเลือก (ผ่านแล้ว)</p>
                                {summary.electiveRequired > 0 && (
                                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                                        electiveComplete
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-white text-amber-800'
                                    }`}>
                                        {electiveComplete ? 'ครบเกณฑ์' : `ขาด ${formatCreditNumber(summary.electiveRemaining)} นก.`}
                                    </span>
                                )}
                            </div>
                            <p className="mt-1.5 text-2xl font-black tabular-nums text-amber-950">
                                {formatCreditNumber(summary.electiveEarned)}
                                {summary.electiveRequired > 0 && (
                                    <span className="ml-1 text-sm font-bold text-amber-700">
                                        / {formatCreditNumber(summary.electiveRequired)} นก.
                                    </span>
                                )}
                            </p>
                            {summary.electiveRequired > 0 && (
                                <div className="mt-2 flex h-1.5 overflow-hidden rounded-full bg-amber-100" aria-hidden="true">
                                    <div
                                        className={`h-full transition-all ${electiveComplete ? 'bg-emerald-600' : 'bg-amber-500'}`}
                                        style={{ width: `${progressPercent(summary.electiveEarned, summary.electiveRequired)}%` }}
                                    />
                                    {summary.electivePending > 0 && (
                                        <div
                                            className="h-full bg-amber-300 transition-all"
                                            style={{ width: `${Math.max(0, progressPercent(summary.electiveProjected, summary.electiveRequired) - progressPercent(summary.electiveEarned, summary.electiveRequired))}%` }}
                                        />
                                    )}
                                </div>
                            )}
                            <p className="mt-2 text-[11px] font-semibold text-slate-600">
                                ผ่านแล้ว {summary.electivePassedCount.toLocaleString('th-TH')} วิชาเลือก
                                {summary.transferredCount > 0 ? ` · เทียบโอน ${summary.transferredCount} วิชา` : ''}
                            </p>
                            {summary.electivePending > 0 && (
                                <p className="mt-0.5 text-[11px] font-bold tabular-nums text-amber-800">
                                    +รอผล {formatCreditNumber(summary.electivePending)} นก. → รวม {formatCreditNumber(summary.electiveProjected)}{summary.electiveRequired > 0 ? `/${formatCreditNumber(summary.electiveRequired)}` : ''} นก.
                                </p>
                            )}
                        </div>

                        {/* 4. KPCH Reference Card */}
                        <button
                            type="button"
                            onClick={() => setActiveTab('kpch')}
                            className={`rounded-2xl border p-4 text-left transition hover:shadow-sm ${
                                kpch.summary.is_complete
                                    ? 'border-emerald-200 bg-emerald-50/70 hover:border-emerald-300'
                                    : 'border-orange-200 bg-orange-50/70 hover:border-orange-300'
                            } ${activeTab === 'kpch' ? 'ring-2 ring-brand-500 ring-offset-1' : ''}`}
                            title="คลิกเพื่อดูรายการกิจกรรม กพช."
                        >
                            <div className="flex items-center justify-between gap-2">
                                <p className={`inline-flex items-center gap-1.5 text-xs font-bold ${
                                    kpch.summary.is_complete ? 'text-emerald-800' : 'text-orange-800'
                                }`}>
                                    <Sparkle size={15} weight="duotone" />
                                    กิจกรรม กพช.
                                </p>
                                <span className={`rounded-full px-2 py-0.5 text-[10px] font-black ${
                                    kpch.summary.is_complete
                                        ? 'bg-emerald-100 text-emerald-800'
                                        : 'bg-white text-orange-800'
                                }`}>
                                    {kpch.summary.is_complete
                                        ? 'ผ่านเกณฑ์'
                                        : `ขาด ${formatCreditNumber(kpch.summary.remaining_hours)} ชม.`}
                                </span>
                            </div>
                            <p className={`mt-1.5 text-2xl font-black tabular-nums ${
                                kpch.summary.is_complete ? 'text-emerald-950' : 'text-orange-950'
                            }`}>
                                {formatCreditNumber(kpch.summary.total_hours)}
                                <span className={`ml-1 text-sm font-bold ${
                                    kpch.summary.is_complete ? 'text-emerald-700' : 'text-orange-700'
                                }`}>
                                    / {kpch.summary.target_hours} ชม.
                                </span>
                            </p>
                            <div className={`mt-2 h-1.5 overflow-hidden rounded-full ${
                                kpch.summary.is_complete ? 'bg-emerald-100' : 'bg-orange-100'
                            }`} aria-hidden="true">
                                <div
                                    className={`h-full rounded-full transition-all ${
                                        kpch.summary.is_complete ? 'bg-emerald-600' : 'bg-orange-500'
                                    }`}
                                    style={{ width: `${kpch.summary.progress_percent}%` }}
                                />
                            </div>
                            <p className="mt-2 flex items-center justify-between gap-2 text-[11px] font-semibold text-slate-600">
                                <span>{kpch.summary.activity_count.toLocaleString('th-TH')} กิจกรรม</span>
                                <span className="font-bold text-brand-700 underline-offset-2 hover:underline">
                                    ดูรายละเอียด →
                                </span>
                            </p>
                        </button>
                    </div>

                    {/* Registered + Pending Credit Projection Banner (Expected Graduation Overview) */}
                    {(summary.pendingCredits > 0 || reportSource === 'expected-graduates') && (
                        <div
                            className="mb-6 rounded-2xl border border-indigo-200 bg-gradient-to-r from-indigo-50/80 via-sky-50/70 to-emerald-50/70 p-4"
                            aria-label="สรุปหน่วยกิตที่ลงทะเบียนและรอผล"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <p className="text-xs font-black text-indigo-950">
                                    สรุปหน่วยกิตที่ลงทะเบียนไปแล้วและรอผล {reportSource === 'expected-graduates' ? '(ตรวจคาดว่าจะจบ)' : ''}
                                </p>
                                {summary.requiredCredits > 0 && (
                                    <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-black ${
                                        allCreditsComplete
                                            ? 'bg-emerald-600 text-white'
                                            : summary.isProjectedComplete
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : 'bg-amber-100 text-amber-900'
                                    }`}>
                                        {allCreditsComplete
                                            ? 'หน่วยกิตผ่านครบเกณฑ์จบแล้ว'
                                            : summary.isProjectedComplete
                                            ? 'ลงทะเบียนครบเกณฑ์จบแล้ว (รอผลสอบ)'
                                            : `ยังขาดอีก ${formatCreditNumber(summary.projectedRemaining)} นก. (บังคับ ${formatCreditNumber(summary.compulsoryProjectedRemaining)} · เลือก ${formatCreditNumber(summary.electiveProjectedRemaining)})`}
                                    </span>
                                )}
                            </div>
                            <div className="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                                <div className="rounded-xl border border-white/80 bg-white/85 px-3.5 py-2.5">
                                    <p className="text-[11px] font-bold text-slate-500">เรียนผ่านแล้ว</p>
                                    <p className="mt-0.5 text-lg font-black tabular-nums text-slate-950">
                                        {formatCreditNumber(summary.earnedCredits)}{' '}
                                        <span className="text-xs font-bold text-slate-500">หน่วยกิต</span>
                                    </p>
                                    <p className="mt-0.5 text-[11px] font-semibold tabular-nums text-slate-600">
                                        บังคับ {formatCreditNumber(summary.compulsoryEarned)} · เลือก {formatCreditNumber(summary.electiveEarned)} นก.
                                    </p>
                                </div>
                                <div className="rounded-xl border border-indigo-200/80 bg-white/90 px-3.5 py-2.5">
                                    <p className="text-[11px] font-bold text-indigo-700">ลงทะเบียนรอผล ({summary.pendingCount} วิชา)</p>
                                    <p className="mt-0.5 text-lg font-black tabular-nums text-indigo-950">
                                        +{formatCreditNumber(summary.pendingCredits)}{' '}
                                        <span className="text-xs font-bold text-indigo-700">หน่วยกิต</span>
                                    </p>
                                    <p className="mt-0.5 text-[11px] font-semibold tabular-nums text-slate-600">
                                        บังคับ {formatCreditNumber(summary.compulsoryPending)} · เลือก {formatCreditNumber(summary.electivePending)} นก.
                                    </p>
                                </div>
                                <div className="rounded-xl border border-emerald-200/80 bg-white/95 px-3.5 py-2.5">
                                    <p className="text-[11px] font-bold text-emerald-700">รวมลงทะเบียนไปแล้วทั้งหมด (ผ่าน + รอผล)</p>
                                    <p className="mt-0.5 text-lg font-black tabular-nums text-emerald-950">
                                        {formatCreditNumber(summary.projectedCredits)}
                                        {summary.requiredCredits > 0 && (
                                            <span className="ml-1 text-xs font-bold text-emerald-700">
                                                / {formatCreditNumber(summary.requiredCredits)} นก.
                                            </span>
                                        )}
                                    </p>
                                    <p className="mt-0.5 text-[11px] font-semibold tabular-nums text-slate-600">
                                        บังคับ {formatCreditNumber(summary.compulsoryProjected)}{summary.compulsoryRequired > 0 ? `/${formatCreditNumber(summary.compulsoryRequired)}` : ''} · เลือก {formatCreditNumber(summary.electiveProjected)}{summary.electiveRequired > 0 ? `/${formatCreditNumber(summary.electiveRequired)}` : ''} นก.
                                    </p>
                                </div>
                            </div>
                        </div>
                    )}

                    {/* Primary View Tabs */}
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
                        <div className="flex flex-wrap gap-1.5" role="tablist" aria-label="เลือกมุมมองข้อมูลนักศึกษา">
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'all'}
                                onClick={() => setActiveTab('all')}
                                className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition ${
                                    activeTab === 'all'
                                        ? 'bg-brand-700 text-white shadow-sm'
                                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                }`}
                            >
                                ทั้งหมด ({rawItems.length})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'graded'}
                                onClick={() => setActiveTab('graded')}
                                className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition ${
                                    activeTab === 'graded'
                                        ? 'bg-emerald-700 text-white shadow-sm'
                                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-emerald-50 hover:text-emerald-800'
                                }`}
                            >
                                <CheckCircle size={14} weight="bold" />
                                เรียนแล้วได้เกรด ({summary.gradedCount})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'pending'}
                                onClick={() => setActiveTab('pending')}
                                className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition ${
                                    activeTab === 'pending'
                                        ? 'bg-slate-800 text-white shadow-sm'
                                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-100'
                                }`}
                            >
                                ลงทะเบียนรอผล ({summary.pendingCount})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'transferred'}
                                onClick={() => setActiveTab('transferred')}
                                className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition ${
                                    activeTab === 'transferred'
                                        ? 'bg-amber-600 text-white shadow-sm'
                                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-amber-50 hover:text-amber-800'
                                }`}
                            >
                                วิชาเทียบโอน ({summary.transferredCount})
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'kpch'}
                                onClick={() => setActiveTab('kpch')}
                                className={`inline-flex items-center gap-1.5 rounded-xl px-3.5 py-1.5 text-xs font-bold transition ${
                                    activeTab === 'kpch'
                                        ? 'bg-orange-600 text-white shadow-sm'
                                        : 'border border-slate-200 bg-white text-slate-700 hover:bg-orange-50 hover:text-orange-800'
                                }`}
                            >
                                <Sparkle size={14} weight="bold" />
                                กิจกรรม กพช. ({kpch.summary.activity_count} · {formatCreditNumber(kpch.summary.total_hours)} ชม.)
                            </button>
                        </div>

                        {activeTab !== 'kpch' && (
                            <select
                                value={selectedTerm}
                                onChange={(e) => setSelectedTerm(e.target.value)}
                                className="h-9 rounded-xl border border-slate-300 bg-white px-3 text-xs font-bold text-slate-800 focus:border-brand-600 focus:outline-none"
                                aria-label="เลือกภาคเรียนที่แสดง"
                            >
                                <option value="">ทุกภาคเรียน ({rawItems.length} รายวิชา)</option>
                                {availableTerms.map((t) => (
                                    <option key={t} value={t}>
                                        ภาคเรียน {t} {term === t ? '(ตามรายงาน)' : ''}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>

                    {/* Secondary Subject Type Filter & Search */}
                    {activeTab !== 'kpch' && (
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-1.5" role="group" aria-label="กรองประเภทวิชาบังคับและวิชาเลือก">
                                <button
                                    type="button"
                                    aria-pressed={typeFilter === 'all'}
                                    onClick={() => setTypeFilter('all')}
                                    className={`rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                                        typeFilter === 'all'
                                            ? 'bg-slate-900 text-white shadow-sm'
                                            : 'border border-slate-200 bg-slate-50 text-slate-700 hover:bg-slate-100'
                                    }`}
                                >
                                    ทุกประเภท ({tabTypeCounts.subjectCount})
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={typeFilter === 'compulsory'}
                                    onClick={() => setTypeFilter('compulsory')}
                                    className={`rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                                        typeFilter === 'compulsory'
                                            ? 'bg-sky-700 text-white shadow-sm'
                                            : 'border border-sky-200 bg-sky-50/70 text-sky-800 hover:bg-sky-100'
                                    }`}
                                >
                                    วิชาบังคับ ({tabTypeCounts.compulsoryCount} วิชา · {formatCreditNumber(tabTypeCounts.compulsoryCredits)} นก.)
                                </button>
                                <button
                                    type="button"
                                    aria-pressed={typeFilter === 'elective'}
                                    onClick={() => setTypeFilter('elective')}
                                    className={`rounded-lg px-3 py-1.5 text-xs font-bold transition ${
                                        typeFilter === 'elective'
                                            ? 'bg-amber-600 text-white shadow-sm'
                                            : 'border border-amber-200 bg-amber-50/70 text-amber-800 hover:bg-amber-100'
                                    }`}
                                >
                                    วิชาเลือก ({tabTypeCounts.electiveCount} วิชา · {formatCreditNumber(tabTypeCounts.electiveCredits)} นก.)
                                </button>
                            </div>

                            <div className="relative w-full sm:w-64">
                                <input
                                    type="text"
                                    value={searchTerm}
                                    onChange={(e) => setSearchTerm(e.target.value)}
                                    placeholder="ค้นหารหัส ชื่อวิชา หรือเกรด..."
                                    className="h-9 w-full rounded-xl border border-slate-300 bg-white pl-8 pr-3 text-xs font-semibold text-slate-900 placeholder:text-slate-400 focus:border-brand-600 focus:outline-none"
                                />
                                <MagnifyingGlass size={16} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" />
                            </div>
                        </div>
                    )}

                    {isPending && <QuerySkeleton rows={6} />}
                    {isError && (
                        <div className="my-6">
                            <QueryError onRetry={() => void refetch()} />
                        </div>
                    )}

                    {/* KPCH Detail Tab */}
                    {!isPending && !isError && activeTab === 'kpch' && (
                        <div className="space-y-4">
                            <div className={`flex flex-wrap items-center justify-between gap-4 rounded-2xl border p-4 ${
                                kpch.summary.is_complete
                                    ? 'border-emerald-200 bg-emerald-50/70'
                                    : 'border-orange-200 bg-orange-50/70'
                            }`}>
                                <div className="flex items-center gap-3">
                                    <span className={`grid size-11 shrink-0 place-items-center rounded-xl bg-white shadow-sm ${
                                        kpch.summary.is_complete ? 'text-emerald-700' : 'text-orange-700'
                                    }`}>
                                        <ClockCounterClockwise size={24} weight="duotone" />
                                    </span>
                                    <div>
                                        <p className="text-xs font-bold text-slate-600">สรุปชั่วโมงกิจกรรมพัฒนาคุณภาพชีวิต (กพช.)</p>
                                        <p className="mt-0.5 text-lg font-black tabular-nums text-slate-950">
                                            สะสม {formatCreditNumber(kpch.summary.total_hours)} / {kpch.summary.target_hours} ชั่วโมง ({kpch.summary.progress_percent}%)
                                        </p>
                                    </div>
                                </div>
                                <StatusBadge tone={kpch.summary.is_complete ? 'success' : 'warning'}>
                                    {kpch.summary.is_complete
                                        ? 'ผ่านเกณฑ์ 200 ชั่วโมง'
                                        : `ขาดอีก ${formatCreditNumber(kpch.summary.remaining_hours)} ชั่วโมง`}
                                </StatusBadge>
                            </div>

                            {kpch.items.length === 0 ? (
                                <div className="grid min-h-48 place-items-center rounded-2xl border border-slate-200 bg-slate-50 p-8 text-center">
                                    <div className="max-w-sm">
                                        <Sparkle size={36} className="mx-auto text-slate-400" weight="duotone" />
                                        <h3 className="mt-2 text-sm font-black text-slate-800">
                                            ไม่พบรายการกิจกรรม กพช.
                                        </h3>
                                        <p className="mt-1 text-xs text-slate-500">
                                            {kpch.summary.total_hours > 0
                                                ? `พบชั่วโมงสะสมรวม ${formatCreditNumber(kpch.summary.total_hours)} ชั่วโมง แต่ไม่มีรายละเอียดรายกิจกรรมในชุดข้อมูล`
                                                : 'ยังไม่มีการบันทึกกิจกรรม กพช. ของนักศึกษาท่านนี้ในระบบ'}
                                        </p>
                                    </div>
                                </div>
                            ) : (
                                <div className="overflow-x-auto rounded-2xl border border-slate-200">
                                    <table className="w-full border-collapse text-sm">
                                        <thead>
                                            <tr className="border-b border-slate-200 bg-slate-50 text-xs font-bold text-slate-600">
                                                <th className="px-4 py-3 text-center">ลำดับ</th>
                                                <th className="px-4 py-3 text-center">ภาคเรียน</th>
                                                <th className="px-4 py-3 text-left">ชื่อกิจกรรม กพช.</th>
                                                <th className="px-4 py-3 text-center">ประเภท</th>
                                                <th className="px-4 py-3 text-right">จำนวนชั่วโมง</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100 bg-white">
                                            {kpch.items.map((activity, idx) => (
                                                <tr key={`${activity.id}-${idx}`} className="transition-colors hover:bg-slate-50/80">
                                                    <td className="px-4 py-3 text-center text-xs font-bold text-slate-500">
                                                        {idx + 1}
                                                    </td>
                                                    <td className="px-4 py-3 text-center font-mono text-xs font-semibold text-slate-700">
                                                        {activity.term || '-'}
                                                    </td>
                                                    <td className="px-4 py-3 font-bold text-slate-950">
                                                        {activity.name || 'ไม่ระบุชื่อกิจกรรม'}
                                                    </td>
                                                    <td className="px-4 py-3 text-center">
                                                        <StatusBadge tone={activity.category === 'transfer' ? 'warning' : 'info'}>
                                                            {kpchCategoryLabel(activity.category)}
                                                        </StatusBadge>
                                                    </td>
                                                    <td className="px-4 py-3 text-right font-mono font-black tabular-nums text-orange-800">
                                                        {formatCreditNumber(activity.hours)} ชม.
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot>
                                            <tr className="border-t-2 border-slate-200 bg-slate-50 text-xs font-black text-slate-900">
                                                <td colSpan={4} className="px-4 py-3 text-right">
                                                    รวมกิจกรรม กพช. ทั้งหมด ({kpch.items.length.toLocaleString('th-TH')} กิจกรรม)
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono text-sm text-orange-900">
                                                    {formatCreditNumber(kpch.summary.total_hours)} ชม.
                                                </td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            )}
                        </div>
                    )}

                    {/* Subjects Table Empty State */}
                    {!isPending && !isError && activeTab !== 'kpch' && filteredItems.length === 0 && (
                        <div className="grid min-h-48 place-items-center rounded-2xl border border-slate-200 bg-slate-50 p-8 text-center">
                            <div className="max-w-sm">
                                <Books size={36} className="mx-auto text-slate-400" weight="duotone" />
                                <h3 className="mt-2 text-sm font-black text-slate-800">
                                    {searchTerm ? 'ไม่พบวิชาที่ตรงกับคำค้นหา' : 'ไม่พบรายการวิชา'}
                                </h3>
                                <p className="mt-1 text-xs text-slate-500">
                                    {selectedTerm
                                        ? `ไม่มีรายวิชาในภาคเรียน ${selectedTerm} ตามเงื่อนไขที่เลือก`
                                        : 'ไม่มีรายวิชาที่ตรงกับตัวกรองปัจจุบัน'}
                                </p>
                                {(selectedTerm || typeFilter !== 'all' || activeTab !== 'all' || searchTerm) && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setSelectedTerm('');
                                            setTypeFilter('all');
                                            setActiveTab('all');
                                            setSearchTerm('');
                                        }}
                                        className="mt-3 inline-flex items-center gap-1.5 rounded-xl border border-brand-300 bg-white px-3 py-1.5 text-xs font-bold text-brand-800 transition hover:bg-brand-50"
                                    >
                                        <ArrowsClockwise size={14} />
                                        แสดงรายวิชาทั้งหมด
                                    </button>
                                )}
                            </div>
                        </div>
                    )}

                    {/* Subjects Table */}
                    {!isPending && !isError && activeTab !== 'kpch' && filteredItems.length > 0 && (
                        <div className="overflow-x-auto rounded-2xl border border-slate-200">
                            <table className="w-full border-collapse text-sm">
                                <thead>
                                    <tr className="border-b border-slate-200 bg-slate-50 text-xs font-bold text-slate-600">
                                        <th className="px-3.5 py-3 text-center">ลำดับ</th>
                                        <th className="px-3.5 py-3 text-left">รหัสวิชา</th>
                                        <th className="px-3.5 py-3 text-left">ชื่อรายวิชา</th>
                                        <th className="px-3.5 py-3 text-center">ประเภท</th>
                                        <th className="px-3.5 py-3 text-center">หน่วยกิต</th>
                                        <th className="px-3.5 py-3 text-center">ภาคเรียน</th>
                                        <th className="px-3.5 py-3 text-center">สถานะ</th>
                                        <th className="px-3.5 py-3 text-center">ผลการเรียน</th>
                                        <th className="px-3.5 py-3 text-center">เข้าสอบ</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100 bg-white">
                                    {filteredItems.map((item, idx) => {
                                        const info = classifySubjectItem(item);
                                        const isReportTerm = Boolean(term && item.term === term);
                                        return (
                                            <tr
                                                key={`${item.code}-${item.term}-${idx}`}
                                                className={`transition-colors hover:bg-slate-50/80 ${
                                                    info.isTransferred
                                                        ? 'bg-amber-50/30'
                                                        : info.isFailed
                                                        ? 'bg-rose-50/25'
                                                        : ''
                                                }`}
                                            >
                                                <td className="px-3.5 py-3 text-center text-xs font-bold text-slate-500">
                                                    {idx + 1}
                                                </td>
                                                <td className="px-3.5 py-3 font-mono text-xs font-black text-slate-900">
                                                    {item.code}
                                                </td>
                                                <td className="px-3.5 py-3 font-bold text-slate-950">
                                                    <span>{item.name}</span>
                                                    {info.isTransferred && (
                                                        <span className="ml-2 inline-flex rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-black text-amber-800">
                                                            เทียบโอน
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3.5 py-3 text-center">
                                                    <StatusBadge tone={info.isCompulsory ? 'info' : 'warning'}>
                                                        {info.isCompulsory ? 'บังคับ' : 'เลือก'}
                                                    </StatusBadge>
                                                </td>
                                                <td className="px-3.5 py-3 text-center font-bold tabular-nums text-slate-900">
                                                    {formatCreditNumber(Number(item.credits) || 0)}
                                                </td>
                                                <td className="px-3.5 py-3 text-center font-mono text-xs text-slate-600">
                                                    <span className={isReportTerm ? 'rounded-md bg-brand-50 px-1.5 py-0.5 font-bold text-brand-800' : ''}>
                                                        {item.term || '-'}
                                                    </span>
                                                </td>
                                                <td className="px-3.5 py-3 text-center">
                                                    {info.status === 'transferred' ? (
                                                        <span className="inline-flex rounded-lg bg-amber-100 px-2 py-0.5 text-xs font-black text-amber-800">
                                                            {subjectStatusLabel(info.status)}
                                                        </span>
                                                    ) : info.status === 'passed' ? (
                                                        <span className="inline-flex rounded-lg bg-emerald-50 px-2 py-0.5 text-xs font-bold text-emerald-800">
                                                            {subjectStatusLabel(info.status)}
                                                        </span>
                                                    ) : info.status === 'failed' ? (
                                                        <span className="inline-flex rounded-lg bg-rose-50 px-2 py-0.5 text-xs font-bold text-rose-700">
                                                            {subjectStatusLabel(info.status)}
                                                        </span>
                                                    ) : (
                                                        <span className="inline-flex rounded-lg bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-700">
                                                            {subjectStatusLabel(info.status)}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-3.5 py-3 text-center">
                                                    <span className={`inline-flex min-w-10 justify-center rounded-lg border px-2 py-0.5 font-mono text-xs font-black tabular-nums ${gradeBadgeClassName(item)}`}>
                                                        {item.grade !== null && item.grade !== undefined && String(item.grade).trim() !== ''
                                                            ? item.grade
                                                            : '-'}
                                                    </span>
                                                </td>
                                                <td className="px-3.5 py-3 text-center">
                                                    {item.exam_attended ? (
                                                        <span className="inline-flex items-center gap-1 text-xs font-bold text-emerald-700">
                                                            <CheckCircle size={14} weight="bold" />
                                                            เข้าสอบ
                                                        </span>
                                                    ) : (
                                                        <span className="text-xs text-slate-400">
                                                            -
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                                <tfoot>
                                    <tr className="border-t-2 border-slate-200 bg-slate-50 text-xs font-black text-slate-800">
                                        <td colSpan={4} className="px-3.5 py-3 text-left sm:text-right">
                                            สรุปรายการที่แสดง ({visibleSummary.subjectCount.toLocaleString('th-TH')} รายวิชา)
                                            <span className="ml-2 font-semibold text-slate-600">
                                                · วิชาบังคับ {formatCreditNumber(visibleSummary.compulsoryCredits)} นก. · วิชาเลือก {formatCreditNumber(visibleSummary.electiveCredits)} นก.
                                            </span>
                                        </td>
                                        <td className="px-3.5 py-3 text-center font-mono text-sm text-brand-900">
                                            {formatCreditNumber(visibleSummary.totalCredits)}
                                        </td>
                                        <td colSpan={4} className="px-3.5 py-3 text-right font-semibold text-emerald-800">
                                            หน่วยกิตผ่านในรายการที่แสดง: {formatCreditNumber(visibleSummary.earnedCredits)} นก.
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                </div>
            </section>
        </div>
    );
}
