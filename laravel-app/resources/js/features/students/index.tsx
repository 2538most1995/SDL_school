import { studentNameExportFields, studentGroupExportFields } from '../../lib/tableExport';
import { PdfFileIcon } from '../../components/FileTypeIcon';
import {
    ArrowLeft,
    ArrowSquareOut,
    BookOpenText,
    CalendarCheck,
    ChartLineUp,
    CheckCircle,
    ClockCounterClockwise,
    GraduationCap,
    Heart,
    IdentificationCard,
    Eye,
    MagnifyingGlass,
    PaintBrush,
    PencilSimple,
    SignOut,
    Sparkle,
    Student,
    User,
    UsersThree,
    X,
} from '@phosphor-icons/react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import type { ColumnDef } from '@tanstack/react-table';
import { Button, Field, Input, Select, Spinner } from '../../components/MaterialUI';
import { useDeferredValue, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { DataTable } from '../../components/DataTable';
import { EllipsisText } from '../../components/EllipsisText';
import { PageHeader } from '../../components/PageHeader';
import { Pagination } from '../../components/Pagination';
import { Panel } from '../../components/Panel';
import { QueryError, QuerySkeleton } from '../../components/QueryState';
import { StatTile } from '../../components/StatTile';
import { StatGrid } from '../../components/StatGrid';
import { FilterToggle } from '../../components/FilterToggle';
import { FilterGrid } from '../../components/FilterGrid';
import { StatusBadge, type StatusTone } from '../../components/StatusBadge';
import { getFeatureData, getFeatureDataWithDemo, sendFeatureData } from '../api';
import { useDemoRole } from '../../context/DemoRoleContext';
import { showErrorAlert, showSuccessAlert } from '../../lib/feedback';
import { useLogout } from '../../lib/useLogout';
import { useRetainedFilterOptions } from '../../lib/useRetainedFilterOptions';
import { summarizeGradeRows, summarizeGradesByTerm } from './gradeSummary';
import { StudentProfileTabs, type StudentProfileDetails } from './StudentProfileTabs';
import { formatThaiDisplayDate } from '../../lib/thaiDate';
import { useSelectedDistrictId } from '../../lib/districtSelection';
import { apiGet } from '../../lib/api';

export function EyeViewIcon({ size = 18, className = '' }: { size?: number; className?: string }) {
    return <Eye size={size} weight="bold" className={className} aria-hidden="true" />;
}

export function FacebookIcon({ className = 'size-4' }: { className?: string }) {
    return (
        <svg viewBox="0 0 24 24" fill="currentColor" className={className} aria-hidden="true">
            <path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
        </svg>
    );
}

export function LineIcon({ className = 'size-4' }: { className?: string }) {
    return (
        <svg viewBox="0 0 24 24" fill="currentColor" className={className} aria-hidden="true">
            <path d="M19.365 9.863c.349 0 .63.285.63.631 0 .345-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .344-.281.629-.63.629h-2.386c-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.629-.631.629-.346 0-.626-.285-.626-.629V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.629-.631.629-.345 0-.627-.285-.627-.629V8.108c0-.345.282-.63.627-.63.349 0 .631.285.631.63v4.771zm-2.466.629H4.917c-.345 0-.63-.285-.63-.629V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .344-.282.629-.629.629M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314" />
        </svg>
    );
}

export type StudentSocial = {
    facebook_url?: string | null;
    facebook_raw?: string | null;
    line_id?: string | null;
    line_url?: string | null;
};

type StudentRow = {
    levelId?: number;
    id: number | string;
    code: string;
    name: string;
    level: string;
    groupCode: string;
    group: string;
    district: string;
    currentTerm: string;
    citizenIdMasked: string;
    birthDate: string;
    gender: string;
    gpax: number;
    creditsEarned: number;
    creditsCurrent: number;
    creditsRequired: number;
    social?: StudentSocial;
};

function sortAcademicTermsDescending(left: string, right: string): number {
    const key = (value: string) => {
        const match = value.match(/^(\d{1,2})\/(\d{2,4})$/);
        if (!match) return 0;
        const semester = Number(match[1]);
        const rawYear = Number(match[2]);
        const year = rawYear < 100 ? 2500 + rawYear : rawYear < 2400 ? rawYear + 543 : rawYear;
        return (year * 10) + semester;
    };

    return key(right) - key(left);
}

function DetailDialog({ title, description, items, onClose }: {
    title: string;
    description?: string;
    items: Array<{ label: string; value: ReactNode }>;
    onClose: () => void;
}) {
    useEffect(() => {
        const previousOverflow = document.body.style.overflow;
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') onClose();
        };
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [onClose]);

    return (
        <div className="fixed inset-0 z-[70] grid place-items-center p-4" role="presentation">
            <button type="button" className="absolute inset-0 bg-slate-950/55" onClick={onClose} aria-label="ปิดรายละเอียด" />
            <section role="dialog" aria-modal="true" aria-labelledby="record-detail-title" className="relative max-h-[min(720px,calc(100dvh-2rem))] w-full max-w-2xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/20">
                <header className="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-slate-100 bg-white px-5 py-4 sm:px-6">
                    <div className="min-w-0">
                        <h2 id="record-detail-title" className="text-xl font-black leading-8 text-slate-950">{title}</h2>
                        {description && <p className="mt-1 text-sm leading-6 text-slate-600">{description}</p>}
                    </div>
                    <button type="button" onClick={onClose} autoFocus className="grid size-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 active:scale-[0.98]" aria-label="ปิดรายละเอียด"><X size={20} weight="bold" /></button>
                </header>
                <dl className="grid gap-3 p-5 sm:grid-cols-2 sm:p-6">
                    {items.map((item) => (
                        <div key={item.label} className="min-w-0 rounded-xl bg-slate-50 p-4">
                            <dt className="text-xs font-bold leading-5 text-slate-500">{item.label}</dt>
                            <dd className="mt-1 break-words text-base font-bold leading-7 text-slate-950">{item.value ?? '-'}</dd>
                        </div>
                    ))}
                </dl>
            </section>
        </div>
    );
}

export function StudentSocialModal({
    student,
    onClose,
    onSaved,
}: {
    student: { code: string; name: string; social?: StudentSocial };
    onClose: () => void;
    onSaved?: () => void;
}) {
    const [facebookUrl, setFacebookUrl] = useState(student.social?.facebook_raw ?? student.social?.facebook_url ?? '');
    const [lineId, setLineId] = useState(student.social?.line_id ?? '');
    const [isSubmitting, setIsSubmitting] = useState(false);
    const queryClient = useQueryClient();

    useEffect(() => {
        const previousOverflow = document.body.style.overflow;
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') onClose();
        };
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [onClose]);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setIsSubmitting(true);
        try {
            await sendFeatureData(`/api/v1/students/${encodeURIComponent(student.code)}/social`, 'PATCH', {
                facebook_url: facebookUrl.trim(),
                line_id: lineId.trim(),
            });
            await queryClient.invalidateQueries({ queryKey: ['students'] });
            await queryClient.invalidateQueries({ queryKey: ['student', student.code] });
            showSuccessAlert('บันทึกช่องทาง Facebook และ LINE สำเร็จ');
            onSaved?.();
            onClose();
        } catch (error) {
            showErrorAlert(error instanceof Error ? error.message : 'ไม่สามารถบันทึกข้อมูลได้ กรุณาลองใหม่อีกครั้ง');
        } finally {
            setIsSubmitting(false);
        }
    };

    const formattedFbPreview = useMemo(() => {
        const fb = facebookUrl.trim();
        if (!fb) return null;
        if (fb.startsWith('http://') || fb.startsWith('https://')) return fb;
        if (fb.startsWith('facebook.com/') || fb.startsWith('www.facebook.com/') || fb.startsWith('fb.com/')) return `https://${fb}`;
        return `https://facebook.com/${fb}`;
    }, [facebookUrl]);

    const formattedLinePreview = useMemo(() => {
        const line = lineId.trim();
        if (!line) return null;
        if (line.startsWith('http://') || line.startsWith('https://')) return line;
        const cleanId = line.replace(/^[@~]/, '');
        return `https://line.me/ti/p/~${cleanId}`;
    }, [lineId]);

    return (
        <div className="fixed inset-0 z-[70] grid place-items-center p-4" role="presentation">
            <button type="button" className="absolute inset-0 bg-slate-950/55 backdrop-blur-[2px]" onClick={onClose} aria-label="ปิดหน้าต่าง" />
            <section role="dialog" aria-modal="true" aria-labelledby="social-modal-title" className="relative w-full max-w-lg overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/20">
                <header className="flex items-start justify-between gap-4 border-b border-slate-100 bg-slate-50/80 px-6 py-4">
                    <div>
                        <h2 id="social-modal-title" className="text-lg font-black text-slate-950">จัดการช่องทางติดต่อโซเชียล</h2>
                        <p className="mt-0.5 text-xs font-semibold text-slate-600">
                            {student.name} <span className="font-mono text-slate-500">({student.code})</span>
                        </p>
                    </div>
                    <button type="button" onClick={onClose} autoFocus className="grid size-9 shrink-0 place-items-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-100 active:scale-[0.98]" aria-label="ปิดหน้าต่าง">
                        <X size={18} weight="bold" />
                    </button>
                </header>

                <form onSubmit={handleSubmit} className="p-6 space-y-4">
                    <div>
                        <label className="flex items-center justify-between text-xs font-bold text-slate-700 mb-1.5">
                            <span className="flex items-center gap-1.5 text-[#1877F2]">
                                <FacebookIcon className="size-4" /> Facebook URL หรือ ชื่อบัญชี
                            </span>
                            {formattedFbPreview && (
                                <a href={formattedFbPreview} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-[11px] text-brand-700 hover:underline">
                                    <span>ทดสอบเปิด</span> <ArrowSquareOut size={12} weight="bold" />
                                </a>
                            )}
                        </label>
                        <Input
                            value={facebookUrl}
                            onChange={(_, data) => setFacebookUrl(data.value)}
                            placeholder="เช่น https://facebook.com/username หรือ ชื่อโปรไฟล์"
                            size="large"
                            className="w-full"
                        />
                        <p className="mt-1 text-[11px] text-slate-500">ระบุได้ทั้งลิงก์ URL เต็ม หรือ Username / ชื่อใน Facebook</p>
                    </div>

                    <div>
                        <label className="flex items-center justify-between text-xs font-bold text-slate-700 mb-1.5">
                            <span className="flex items-center gap-1.5 text-[#059639]">
                                <LineIcon className="size-4" /> LINE ID หรือ ลิงก์ LINE
                            </span>
                            {formattedLinePreview && (
                                <a href={formattedLinePreview} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-[11px] text-[#059639] hover:underline">
                                    <span>ทดสอบเปิด</span> <ArrowSquareOut size={12} weight="bold" />
                                </a>
                            )}
                        </label>
                        <Input
                            value={lineId}
                            onChange={(_, data) => setLineId(data.value)}
                            placeholder="เช่น my_line_id หรือ @line_id หรือ https://line.me/ti/p/~..."
                            size="large"
                            className="w-full"
                        />
                        <p className="mt-1 text-[11px] text-slate-500">ระบุ Line ID หรือ ลิงก์เพิ่มเพื่อน Line เพื่อให้คลิกติดต่อได้ทันที</p>
                    </div>

                    <div className="mt-6 flex items-center justify-end gap-2 border-t border-slate-100 pt-4">
                        <Button type="button" appearance="subtle" onClick={onClose} disabled={isSubmitting}>
                            ยกเลิก
                        </Button>
                        <Button type="submit" appearance="primary" disabled={isSubmitting}>
                            {isSubmitting ? 'กำลังบันทึก...' : 'บันทึกข้อมูล'}
                        </Button>
                    </div>
                </form>
            </section>
        </div>
    );
}

function shortEducationLevel(level: string): string {
    return ({ 'ประถมศึกษา': 'ประถม', 'มัธยมศึกษาตอนต้น': 'ม.ต้น', 'มัธยมศึกษาตอนปลาย': 'ม.ปลาย' } as Record<string, string>)[level] ?? level;
}

type FilterOption = { value: string | number; label: string };
type StudentDirectoryMeta = {
    mode?: string;
    snapshot_note?: string;
    current_term?: string | null;
    selected_term?: string | null;
    pagination: { current_page: number; per_page: number; total: number; last_page: number; from: number | null; to: number | null };
    filter_options: { levels: FilterOption[]; groups: FilterOption[]; terms: FilterOption[]; districts: FilterOption[] };
    summary: { total: number; male: number; female: number; groups: number; levels: number; average_gpax: number | null };
};

const studentSearchDelay = 450;

export function StudentsPage() {
    const { role } = useDemoRole();
    const [urlFilters, setUrlFilters] = useSearchParams();
    const districtId = useSelectedDistrictId();
    const scope = `${role}|${districtId}`;
    const [search, setSearch] = useState(() => urlFilters.get('search') ?? '');
    const [isComposing, setIsComposing] = useState(false);
    const [filters, setFilters] = useState(() => ({
        scope,
        search: search.trim(),
        level: urlFilters.get('level') ?? '',
        group: urlFilters.get('group') ?? '',
        term: urlFilters.get('term') ?? '',
        page: Math.max(1, Number(urlFilters.get('page')) || 1),
        perPage: Math.min(1000, Math.max(1, Number(urlFilters.get('per_page')) || 25)),
        showLoading: true,
    }));
    const [filtersOpen, setFiltersOpen] = useState(true);
    const [editingSocialStudent, setEditingSocialStudent] = useState<{ code: string; name: string; social?: StudentSocial } | null>(null);
    const canFilterGroups = role === 'teacher' || role === 'admin' || role === 'super_admin';
    const canEditSocial = canFilterGroups;
    const { level, term, page, perPage, search: appliedSearch } = filters;
    const group = canFilterGroups ? filters.group : '';
    const normalizedSearch = search.trim();
    const searchPending = isComposing || normalizedSearch !== appliedSearch;
    const scopeReady = scope === filters.scope;
    const queryClient = useQueryClient();

    useEffect(() => {
        if (scopeReady) return;
        setSearch('');
        setIsComposing(false);
        setEditingSocialStudent(null);
        setFilters((current) => ({ ...current, scope, search: '', term: '', group: '', level: '', page: 1, showLoading: true }));
    }, [scope, scopeReady]);

    useEffect(() => {
        if (!scopeReady || isComposing || normalizedSearch === appliedSearch) return;

        const timer = window.setTimeout(() => {
            setFilters((current) => ({ ...current, search: normalizedSearch, page: 1, showLoading: false }));
        }, studentSearchDelay);
        return () => window.clearTimeout(timer);
    }, [appliedSearch, isComposing, normalizedSearch, scopeReady]);

    const queryString = useMemo(() => {
        const params = new URLSearchParams({ page: String(page), per_page: String(perPage) });
        if (appliedSearch) params.set('search', appliedSearch);
        if (level) params.set('level', level);
        if (term) params.set('term', term);
        if (group) params.set('group', group);

        return params.toString();
    }, [appliedSearch, group, level, term, page, perPage]);
    const queryKey = useMemo(() => ['students', role, districtId, queryString] as const, [role, districtId, queryString]);

    useEffect(() => {
        if (scopeReady) setUrlFilters(new URLSearchParams(queryString), { replace: true });
    }, [queryString, scopeReady, setUrlFilters]);

    useEffect(() => {
        // A pending edit should not let the previous term or search replace the visible rows.
        if (searchPending) void queryClient.cancelQueries({ queryKey, exact: true });
    }, [queryClient, queryKey, searchPending]);

    const students = useQuery({
        queryKey,
        enabled: scopeReady && !searchPending,
        meta: { loadingIndicator: 'silent' },
        queryFn: async ({ signal }) => {
            type StudentApi = {
                code: string;
                full_name: string;
                district: { name: string };
                level: { id: number; label: string };
                group: { code: string; name: string };
                current_term: string;
                demographics?: { citizen_id?: string; citizen_id_masked?: string; birth_date?: string; gender?: string };
                academic: { gpax: number; credits_earned: number; credits_current: number; credits_required: number };
                social?: StudentSocial;
            };
            const response = await apiGet<StudentRow[] | StudentApi[]>(
                `/api/v1/students?${queryString}`,
                signal,
                { 'X-District-Id': districtId ?? '' },
            );
            const data = response.data.map((student): StudentRow => 'full_name' in student ? {
                id: `${student.level.id}|${student.code}`,
                levelId: student.level.id,
                code: student.code,
                name: student.full_name,
                level: student.level.label,
                groupCode: student.group.code,
                group: student.group.name,
                district: student.district.name,
                currentTerm: student.current_term,
                citizenIdMasked: student.demographics?.citizen_id ?? student.demographics?.citizen_id_masked ?? '-',
                birthDate: formatThaiDisplayDate(student.demographics?.birth_date),
                gender: student.demographics?.gender ?? '-',
                gpax: student.academic.gpax,
                creditsEarned: student.academic.credits_earned,
                creditsCurrent: student.academic.credits_current,
                creditsRequired: student.academic.credits_required,
                social: student.social,
            } : student);
            return { data, meta: response.meta as unknown as StudentDirectoryMeta, queryString };
        },
        placeholderData: (previous, previousQuery) => previousQuery?.queryKey[1] === role && previousQuery?.queryKey[2] === districtId ? previous : undefined,
    });

    const directory = scopeReady ? students.data : undefined;
    const rows = directory?.data ?? [];
    const meta = directory?.meta;
    const pagination = meta?.pagination;
    const summary = meta?.summary;
    const selectedTerm = term || meta?.selected_term || '';
    const displayedTerm = meta?.selected_term ?? selectedTerm;
    const hasHistoricalFilter = Boolean(term && term !== meta?.current_term);
    const isHistoricalTerm = Boolean(displayedTerm && meta?.current_term && displayedTerm !== meta.current_term);
    const displayedQuery = directory?.queryString ?? queryString;
    const profileUrl = (row: StudentRow) => `/students/${encodeURIComponent(row.code)}?${new URLSearchParams({ term: displayedTerm, ...(row.levelId ? { level: String(row.levelId) } : {}), return: `/students?${displayedQuery}` })}`;
    const updating = searchPending || students.isFetching || students.isPlaceholderData;
    const retainedGroupOptions = useRetainedFilterOptions(
        (meta?.filter_options.groups ?? []).map((option) => ({ value: String(option.value), label: option.label })),
        group,
    );

    const columns = useMemo<ColumnDef<StudentRow>[]>(() => [
        {
            accessorKey: 'code',
            header: 'รหัสนักศึกษา',
            size: 125,
            cell: ({ getValue }) => <span className="whitespace-nowrap font-mono text-xs" style={{ color: 'var(--ui-text-muted)' }}>{getValue<string>()}</span>,
        },
        {
            accessorKey: 'name',
            header: 'ชื่อ - สกุล',
            size: 195,
            cell: ({ row }) => (
                <div className="min-w-0">
                    <Link to={profileUrl(row.original)} className="block min-w-0 text-sm font-semibold leading-6 text-slate-950 hover:text-brand-700"><EllipsisText title={row.original.name}>{row.original.name}</EllipsisText></Link>
                </div>
            ),
        },
        { accessorKey: 'level', header: 'ระดับชั้น', size: 95, meta: { exportFields: [{ header: 'ระดับชั้น', value: (row) => row.level }] }, cell: ({ getValue }) => <span className="text-xs" title={getValue<string>()}>{shortEducationLevel(getValue<string>())}</span> },
        {
            accessorKey: 'group',
            header: 'กลุ่มเรียน',
            size: 200,
            meta: { exportFields: [{ header: 'กลุ่มเรียน', value: (row) => row.group }, { header: 'รหัสกลุ่มเรียน', value: (row) => row.groupCode }] },
            cell: ({ row }) => <div className="min-w-0"><EllipsisText title={row.original.group}><span className="text-[13px] font-medium leading-5 text-slate-900">{row.original.group}</span></EllipsisText><span className="mt-0.5 block font-mono text-xs text-slate-500">{row.original.groupCode}</span></div>,
        },
        { accessorKey: 'citizenIdMasked', header: 'เลขบัตรประชาชน', size: 155, meta: { compactSize: 92, compactTextAlign: 'center' }, cell: ({ getValue }) => <span className="whitespace-nowrap font-mono text-xs text-slate-700">{getValue<string>()}</span> },
        {
            accessorKey: 'birthDate',
            header: 'วันเกิด',
            size: 140,
            meta: { compactSize: 100, compactTextAlign: 'center' },
            cell: ({ getValue }) => {
                const val = getValue<string>() || '';
                const clean = val.replace(/^[/ ]+|[/ ]+$/g, '').trim();
                return <span className="whitespace-nowrap tabular-nums text-slate-600">{clean ? clean : '-'}</span>;
            },
        },
        {
            id: 'details',
            header: 'จัดการ',
            size: 340,
            meta: { compactSize: 220, compactTextAlign: 'center' },
            enableSorting: false,
            cell: ({ row }) => (
                <div className="student-directory-actions flex flex-nowrap items-center justify-center gap-1.5 whitespace-nowrap">
                    <Link
                        to={profileUrl(row.original)}
                        className="responsive-table-action inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-teal-200/90 bg-teal-50/80 px-2.5 py-1.5 text-xs font-bold text-teal-800 shadow-2xs hover:border-teal-300 hover:bg-teal-100/90 active:scale-[0.98] transition"
                        aria-label={`เปิดรายละเอียด ${row.original.name}`}
                    >
                        <EyeViewIcon size={17} className="text-teal-700" /> <span>เปิดดู</span>
                    </Link>

                    <Link
                        to={`/learning/schedule?student=${encodeURIComponent(String(row.original.code || row.original.id))}&auto=1`}
                        className="responsive-table-action inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1.5 text-xs font-bold text-sky-800 hover:bg-sky-100 active:scale-[0.98] transition"
                        aria-label={`สร้างตารางสอบ ${row.original.name}`}
                    >
                        <PdfFileIcon size={14} /> <span>ตารางสอบ</span>
                    </Link>

                    {row.original.social?.facebook_url && (
                        <a
                            href={row.original.social.facebook_url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex shrink-0 items-center justify-center rounded-lg border border-[#1877F2]/30 bg-[#1877F2]/10 p-1.5 text-xs font-bold text-[#1877F2] hover:bg-[#1877F2]/20 active:scale-[0.98] transition"
                            title={`เปิด Facebook: ${row.original.social.facebook_raw || row.original.name}`}
                            aria-label={`Facebook ของ ${row.original.name}`}
                        >
                            <FacebookIcon className="size-3.5" />
                        </a>
                    )}

                    {(row.original.social?.line_url || row.original.social?.line_id) && (
                        <a
                            href={row.original.social.line_url ?? `https://line.me/ti/p/~${row.original.social.line_id}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex shrink-0 items-center justify-center rounded-lg border border-[#06C755]/30 bg-[#06C755]/10 p-1.5 text-xs font-bold text-[#059639] hover:bg-[#06C755]/20 active:scale-[0.98] transition"
                            title={`เปิด LINE ID: ${row.original.social.line_id}`}
                            aria-label={`LINE ของ ${row.original.name}`}
                        >
                            <LineIcon className="size-3.5" />
                        </a>
                    )}

                    {canEditSocial && (
                        <button
                            type="button"
                            onClick={() => setEditingSocialStudent({
                                code: row.original.code,
                                name: row.original.name,
                                social: row.original.social,
                            })}
                            className="inline-flex shrink-0 items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-100 hover:text-slate-900 active:scale-[0.98] transition"
                            title="แก้ไข / เพิ่ม Facebook & LINE"
                            aria-label={`แก้ไขโซเชียล ${row.original.name}`}
                        >
                            <PencilSimple size={13} weight="bold" />
                            <span>{row.original.social?.facebook_url || row.original.social?.line_id ? 'โซเชียล' : '+โซเชียล'}</span>
                        </button>
                    )}
                </div>
            ),
        },
    ], [canEditSocial, displayedTerm, displayedQuery]);

    const updateFilters = (changes: Partial<Pick<typeof filters, 'term' | 'level' | 'group' | 'page' | 'perPage'>>) => {
        setFilters((current) => ({ ...current, ...changes, showLoading: true }));
    };

    const resetFilters = () => {
        setSearch('');
        setFilters((current) => ({ ...current, search: '', level: '', group: '', term: '', page: 1, showLoading: true }));
    };

    return (
        <div>
            <PageHeader
                category="ฐานข้อมูลนักศึกษา"
                title="ข้อมูลนักศึกษา"
                description="เลือกดูข้อมูลนักศึกษาตามภาคเรียน ระดับชั้น และกลุ่มเรียน"
                icon={UsersThree}
                illustration
                actions={<StatusBadge tone={isHistoricalTerm ? "warning" : "success"}>{meta?.selected_term ? `ภาคเรียน ${meta.selected_term}${meta.selected_term === meta.current_term ? ' (ปัจจุบัน)' : ' (ย้อนหลัง)'}` : 'ข้อมูลภาคเรียนปัจจุบัน'}</StatusBadge>}
            />

            {isHistoricalTerm && <p role="status" className="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">กำลังดูภาคเรียน {displayedTerm} · {meta?.snapshot_note ?? 'ชื่อและข้อมูลส่วนตัวเป็นข้อมูลจากชุด ITW ล่าสุด'}</p>}
            <StatGrid>
                <StatTile label="นักศึกษาที่พบ" value={pagination?.total ?? 0} unit="คน" detail="ครบทุกหน้าตามตัวกรอง" icon={Student} tone="sky" />
                <StatTile label="กลุ่มเรียน" value={summary?.groups ?? 0} unit="กลุ่ม" detail="กลุ่มในผลลัพธ์ปัจจุบัน" icon={GraduationCap} tone="emerald" />
                <StatTile label="ชาย / หญิง" value={`${summary?.male ?? 0} / ${summary?.female ?? 0}`} unit="คน" detail="ตามข้อมูลที่มีในระบบ" icon={UsersThree} tone="amber" />
                <StatTile label="GPAX เฉลี่ย" value={summary?.average_gpax ?? '-'} detail={isHistoricalTerm ? `สะสมถึงภาคเรียน ${displayedTerm}` : "จากคะแนนเต็ม 4.00"} icon={ChartLineUp} tone="violet" />
            </StatGrid>

            <Panel title="รายชื่อนักศึกษา" icon={UsersThree} description={pagination ? `แสดง ${pagination.from ?? 0}-${pagination.to ?? 0} จากทั้งหมด ${pagination.total} คน` : 'ข้อมูลส่วนบุคคลละเอียดจะแสดงตามสิทธิ์ของผู้ใช้งาน'} action={<div className="flex flex-wrap items-center gap-2"><FilterToggle expanded={filtersOpen} controls="student-directory-filters" activeCount={[normalizedSearch, level, group, hasHistoricalFilter].filter(Boolean).length} onToggle={() => setFiltersOpen((open) => !open)} />{(normalizedSearch || level || group || hasHistoricalFilter) && <Button type="button" appearance="subtle" icon={<X size={15} />} onClick={resetFilters}>ล้างตัวกรองทั้งหมด</Button>}</div>}>
                <FilterGrid id="student-directory-filters" open={filtersOpen} columns={canFilterGroups ? 4 : 3}>
                    <Field label="ภาคเรียน">
                        <Select value={selectedTerm} onChange={(_, data) => updateFilters({ term: data.value, group: '', page: 1 })} size="large" disabled={!meta}>
                            {!meta?.filter_options.terms?.length && <option value="">ภาคเรียนปัจจุบัน</option>}
                            {(meta?.filter_options.terms ?? []).map((option) => <option key={option.value} value={String(option.value)}>{option.label}{String(option.value) === meta?.current_term ? ' (ปัจจุบัน)' : ''}</option>)}
                        </Select>
                    </Field>
                    <Field label="ค้นหา">
                        <Input
                            value={search}
                            onChange={(_, data) => setSearch(data.value)}
                            onCompositionStart={() => setIsComposing(true)}
                            onCompositionEnd={() => setIsComposing(false)}
                            contentBefore={<MagnifyingGlass size={18} aria-hidden="true" />}
                            placeholder="ชื่อ รหัส หรือกลุ่ม"
                            size="large"
                        />
                    </Field>
                    <Field label="ระดับการศึกษา">
                        <Select value={level} onChange={(_, data) => updateFilters({ level: data.value, group: '', page: 1 })} size="large">
                            <option value="">ทั้งหมด</option>
                            <option value="1">ประถมศึกษา</option>
                            <option value="2">มัธยมศึกษาตอนต้น</option>
                            <option value="3">มัธยมศึกษาตอนปลาย</option>
                        </Select>
                    </Field>
                    {canFilterGroups && <Field label="กลุ่มเรียน">
                        <Select value={group} onChange={(_, data) => updateFilters({ group: data.value, page: 1 })} size="large">
                            <option value="">{role === 'teacher' ? 'เฉพาะกลุ่มที่รับผิดชอบ' : 'ทุกกลุ่มเรียน'}</option>
                            {retainedGroupOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                        </Select>
                    </Field>}
                </FilterGrid>
                <div className="min-h-5">
                    {filters.showLoading && !searchPending && students.isFetching && (
                        <Spinner label="กำลังโหลดรายชื่อนักศึกษา" size="tiny" className="motion-reduce:[&_.MuiCircularProgress-root]:hidden" />
                    )}
                </div>
                {!searchPending && students.isError && <QueryError onRetry={() => students.refetch()} />}
                <div aria-busy={updating}>
                    {directory && <DataTable data={rows} columns={columns} exportDisabled={updating || students.isError} pageSize={pagination?.per_page ?? perPage} showPagination={false} minWidth="wide" responsiveMode="cards" emptyTitle="ไม่พบนักศึกษา" emptyDescription="ลองเปลี่ยนคำค้น ระดับ หรือกลุ่มเรียน" />}
                    {pagination && <Pagination currentPage={pagination.current_page} totalPages={pagination.last_page} totalItems={pagination.total} pageSize={pagination.per_page} itemLabel="คน" disabled={updating} onPageChange={(nextPage) => updateFilters({ page: nextPage })} onPageSizeChange={(nextPageSize) => updateFilters({ perPage: nextPageSize, page: 1 })} />}
                </div>
            </Panel>
            {scopeReady && editingSocialStudent && (
                <StudentSocialModal
                    student={editingSocialStudent}
                    onClose={() => setEditingSocialStudent(null)}
                />
            )}
        </div>
    );
}

type StudentDetail = {
    id: number | string;
    code: string;
    name: string;
    level: string;
    groupCode: string;
    group: string;
    district: string;
    currentTerm: string;
    enrollmentTerm: string;
    citizenIdMasked: string;
    birthDate: string;
    gender: string;
    age: string;
    phone: string;
    email: string;
    registeredAddress: string;
    currentAddress: string;
    applicationDate: string;
    lastUpdated: string;
    creditsEarned: number;
    creditsCurrent: number;
    creditsRequired: number;
    compulsory: { earned: number; required: number; remaining: number };
    elective: { earned: number; required: number; remaining: number };
    gpax: number;
    activityHours: number;
    moralResult: string;
    social?: StudentSocial;
    profile?: StudentProfileDetails;
    guardian?: { name?: string; phone_masked?: string };
};

type KpchDetailRow = {
    id: string;
    name: string;
    term: string;
    hours: number;
    category: string;
    completed_on: string | null;
};

type MoralDetailAssessment = {
    term: string;
    categories: Array<{ name: string; items: Array<{ label: string; score: number | null }> }>;
    summary: { score: number; maximum_score: number; percent: number; result: string };
    assessed_on: string | null;
};

type MoralDetailRow = {
    id: string;
    term: string;
    group: string;
    item: string;
    score: number | null;
    result: string;
    assessmentResult: string;
};

type StaffGradeDetailRow = {
    student_code: string;
    subject: { code: string; name: string; credits: number; type: string };
    term: string;
    grade: string | null;
    numeric_grade: number | null;
    is_passed: boolean;
    is_transferred: boolean;
    is_remedial?: boolean;
    exam_attended: boolean;
    assessment_scores?: Array<number | null>;
    coursework_score?: number | null;
    final_exam_score?: number | null;
    total_score?: number | null;
    learning_method?: string | null;
};

type StaffGradeTotals = {
    earned_credits: number;
    compulsory_credits: number;
    elective_credits: number;
    graded_credits: number;
    registered_subjects: number;
    passed_subjects: number;
};

type StaffGradeSummary = StaffGradeTotals & {
    gpax: number | null;
    term_summaries: Array<StaffGradeTotals & { term: string; gpa: number | null }>;
};

export function StudentDetailPage() {
    const { studentId = '1' } = useParams();
    const { role } = useDemoRole();
    const [editingSocial, setEditingSocial] = useState(false);
    const [academicDialog, setAcademicDialog] = useState<'grades' | 'kpch' | null>(null);
    const canEditSocial = role === 'teacher' || role === 'admin' || role === 'super_admin';

    const [detailParams] = useSearchParams();
    const detailTerm = detailParams.get('term') ?? '';
    const detailLevel = detailParams.get('level') ?? '';
    const detailQuery = new URLSearchParams();
    if (detailTerm) detailQuery.set('term', detailTerm);
    if (detailLevel) detailQuery.set('level', detailLevel);
    const returnPath = detailParams.get('return') ?? '/students';
    const backPath = /^\/students(?:\?|$)/.test(returnPath) ? returnPath : '/students';
    const detailDistrict = window.localStorage.getItem('sena-district-id');

    const student = useQuery({
        queryKey: ['student', role, detailDistrict, studentId, detailTerm, detailLevel],
        queryFn: async ({ signal }) => {
            type StudentDetailApi = {
                code: string; full_name?: string; name?: { full_name: string }; level: { label: string }; group: { code: string; name: string }; district: { name: string };
                current_term: string; enrollment_term: string;
                contact?: {
                    phone?: string; phone_masked?: string; email?: string; email_masked?: string; registered_address?: string; current_address?: string;
                    facebook_url?: string; facebook_raw?: string; line_id?: string; line_url?: string;
                };
                social?: StudentSocial;
                profile?: StudentProfileDetails;
                guardian?: { name?: string; phone_masked?: string };
                demographics?: { citizen_id?: string; citizen_id_masked?: string; birth_date?: string; gender?: string; age?: number; application_date?: string; last_updated?: string };
                academic: {
                    credits_earned: number; credits_current: number; credits_required: number; gpax: number; kpch_hours: number; moral_result: string;
                    compulsory: { earned: number; required: number; remaining: number };
                    elective: { earned: number; required: number; remaining: number };
                };
            };
            const response = await getFeatureData<StudentDetail | StudentDetailApi>(`/api/v1/students/${encodeURIComponent(studentId)}?${detailQuery.toString()}`, signal);
            if ('academic' in response.data) {
                const api = response.data;
                const data: StudentDetail = {
                    id: api.code, code: api.code, name: api.name?.full_name ?? api.full_name ?? api.code, level: api.level.label, groupCode: api.group.code, group: api.group.name,
                    district: api.district.name, currentTerm: api.current_term, enrollmentTerm: api.enrollment_term,
                    citizenIdMasked: api.demographics?.citizen_id ?? api.demographics?.citizen_id_masked ?? '-', birthDate: api.demographics?.birth_date ?? '-', gender: api.demographics?.gender ?? '-', age: api.demographics?.age ? String(api.demographics.age) : '-',
                    phone: api.contact?.phone ?? api.contact?.phone_masked ?? '-', email: api.contact?.email ?? api.contact?.email_masked ?? '-',
                    registeredAddress: api.contact?.registered_address ?? '-', currentAddress: api.contact?.current_address ?? '-',
                    applicationDate: api.demographics?.application_date ?? '-', lastUpdated: api.demographics?.last_updated ?? '-',
                    creditsEarned: api.academic.credits_earned, creditsCurrent: api.academic.credits_current, creditsRequired: api.academic.credits_required,
                    compulsory: api.academic.compulsory, elective: api.academic.elective, gpax: api.academic.gpax, activityHours: api.academic.kpch_hours, moralResult: api.academic.moral_result,
                    profile: api.profile,
                    guardian: api.guardian,
                    social: api.social ?? {
                        facebook_url: api.contact?.facebook_url,
                        facebook_raw: api.contact?.facebook_raw,
                        line_id: api.contact?.line_id,
                        line_url: api.contact?.line_url,
                    },
                };
                return { ...response, data };
            }
            return { ...response, data: response.data };
        },
    });

    if (student.isPending) return <QuerySkeleton rows={7} />;
    if (student.isError) return <QueryError onRetry={() => student.refetch()} />;

    const data = student.data.data;
    return (
        <div>
            <Link to={backPath} className="mb-4 inline-flex items-center gap-2 text-sm font-bold text-brand-700 hover:text-brand-900">
                <ArrowLeft size={17} weight="bold" /> กลับไปรายชื่อนักศึกษา
            </Link>
            <PageHeader category={data.code} title={data.name} description={`${data.level} · ${data.group}`} icon={IdentificationCard} />
            {detailTerm && <p role="status" className="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">ภาคเรียนที่เลือก {detailTerm} · คะแนน หน่วยกิต และ กพช. สะสมถึงเทอมนี้ ข้อมูลส่วนตัวและกลุ่มเรียนจากชุด ITW ล่าสุด</p>}
            <div className="mb-4 flex flex-wrap gap-2"><Button appearance="outline" onClick={() => setAcademicDialog('grades')}>ดูผลการเรียน{detailTerm ? ` ${detailTerm}` : ''}</Button><Button appearance="outline" onClick={() => setAcademicDialog('kpch')}>ดูกิจกรรม กพช.{detailTerm ? ` ${detailTerm}` : ''}</Button></div>
            {academicDialog && <StaffAcademicDetailDialog kind={academicDialog} student={{ code: data.code, name: data.name, level: data.level, levelId: detailLevel || undefined, group: data.group, groupCode: data.groupCode, gpax: data.gpax, creditsEarned: data.creditsEarned, creditsRequired: data.creditsRequired, kpchHours: data.activityHours, moralResult: data.moralResult }} term={detailTerm} onClose={() => setAcademicDialog(null)} />}
            <StudentProfileTabs key={`${studentId}-${detailTerm}-${detailLevel}`} student={data} academicTerm={detailTerm || undefined} addressContent={
                <Panel title="ที่อยู่และข้อมูลติดต่อ" description="ที่อยู่ตามทะเบียน ที่อยู่ปัจจุบัน และช่องทางติดต่อ">
                    <div className="mb-4 flex justify-end">
                        {canEditSocial && (
                            <button
                                type="button"
                                onClick={() => setEditingSocial(true)}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-bold text-brand-800 hover:bg-brand-100 active:scale-[0.98]"
                            >
                                <PencilSimple size={15} weight="bold" />
                                <span>จัดการ Facebook & LINE</span>
                            </button>
                        )}
                    </div>
                    <dl className="grid gap-3 sm:grid-cols-2">
                        <div className="min-w-0 rounded-xl bg-brand-50 p-4"><dt className="text-xs font-bold text-brand-800">โทรศัพท์</dt><dd className="mt-1 break-words font-bold leading-7 text-slate-950">{data.phone}</dd></div>
                        <div className="min-w-0 rounded-xl bg-brand-50 p-4"><dt className="text-xs font-bold text-brand-800">อีเมล</dt><dd className="mt-1 break-all font-bold leading-7 text-slate-950">{data.email}</dd></div>
                        <div className="min-w-0 rounded-xl border p-4" style={{ borderColor: 'var(--ui-border)', background: 'var(--ui-surface-muted)' }}>
                            <dt className="flex items-center justify-between text-xs font-bold text-[#1877F2]">
                                <span className="flex items-center gap-1.5"><FacebookIcon className="size-4" /> Facebook</span>
                                {data.social?.facebook_url && (
                                    <a href={data.social.facebook_url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-[#1877F2] hover:underline">
                                        <span>เปิดโปรไฟล์</span> <ArrowSquareOut size={13} weight="bold" />
                                    </a>
                                )}
                            </dt>
                            <dd className="mt-1 break-words font-bold leading-7 text-slate-950">
                                {data.social?.facebook_raw || data.social?.facebook_url || <span className="font-normal text-slate-400">ยังไม่ได้ระบุ</span>}
                            </dd>
                        </div>
                        <div className="min-w-0 rounded-xl border p-4" style={{ borderColor: 'var(--ui-border)', background: 'var(--ui-surface-muted)' }}>
                            <dt className="flex items-center justify-between text-xs font-bold text-[#059639]">
                                <span className="flex items-center gap-1.5"><LineIcon className="size-4" /> LINE</span>
                                {(data.social?.line_url || data.social?.line_id) && (
                                    <a href={data.social.line_url ?? `https://line.me/ti/p/~${data.social.line_id}`} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-[#059639] hover:underline">
                                        <span>เปิด LINE</span> <ArrowSquareOut size={13} weight="bold" />
                                    </a>
                                )}
                            </dt>
                            <dd className="mt-1 break-words font-bold leading-7 text-slate-950">
                                {data.social?.line_id ? (
                                    <span className="font-mono">{data.social.line_id}</span>
                                ) : (
                                    <span className="font-normal text-slate-400">ยังไม่ได้ระบุ</span>
                                )}
                            </dd>
                        </div>
                        <div className="min-w-0 rounded-xl bg-slate-50 p-4"><dt className="text-xs font-bold text-slate-500">ที่อยู่ตามทะเบียน</dt><dd className="mt-1 whitespace-pre-wrap break-words font-bold leading-7 text-slate-950">{data.registeredAddress}</dd></div>
                        <div className="min-w-0 rounded-xl bg-slate-50 p-4"><dt className="text-xs font-bold text-slate-500">ที่อยู่ปัจจุบัน</dt><dd className="mt-1 whitespace-pre-wrap break-words font-bold leading-7 text-slate-950">{data.currentAddress}</dd></div>
                    </dl>
                </Panel>
            } />
            {editingSocial && (
                <StudentSocialModal
                    student={{ code: data.code, name: data.name, social: data.social }}
                    onClose={() => setEditingSocial(false)}
                />
            )}
        </div>
    );
}

type GradeRow = { code: string; subject: string; credits: number; type: 'compulsory' | 'elective'; grade: string; term: string };
const demoGrades: GradeRow[] = [
    { code: 'ทช31001', subject: 'เศรษฐกิจพอเพียง', credits: 1, type: 'compulsory', grade: '3.5', term: '1/2569' },
    { code: 'พท31001', subject: 'ภาษาไทย', credits: 5, type: 'compulsory', grade: '3.0', term: '1/2569' },
    { code: 'พว31001', subject: 'วิทยาศาสตร์', credits: 5, type: 'compulsory', grade: '3.5', term: '1/2569' },
    { code: 'สค32034', subject: 'การเงินเพื่อชีวิต', credits: 3, type: 'elective', grade: '4.0', term: '1/2569' },
];

export function GradesPage() {
    const { role } = useDemoRole();

    return role === 'student' ? <StudentGradesPage /> : <StaffStudentMetricPage kind="grades" />;
}

export function SemesterGpaPage() {
    const district = useSelectedDistrictId();

    return <StaffStudentMetricPage key={district} kind="grades" semesterGpa />;
}

function StudentGradesPage() {
    const [term, setTerm] = useState('');
    const grades = useQuery({
        queryKey: ['grades', 'all'],
        queryFn: ({ signal }) => getFeatureDataWithDemo<GradeRow[]>('/api/v1/grades', demoGrades, signal),
    });
    const rows = grades.data?.data ?? [];
    const terms = useMemo(() => Array.from(new Set(rows.map((row) => row.term).filter(Boolean))).sort(sortAcademicTermsDescending), [rows]);
    const filteredRows = useMemo(() => term ? rows.filter((row) => row.term === term) : rows, [rows, term]);
    const cumulativeSummary = useMemo(() => summarizeGradeRows(rows), [rows]);
    const selectedSummary = useMemo(() => summarizeGradeRows(filteredRows), [filteredRows]);
    const termSummaries = useMemo(() => summarizeGradesByTerm(rows).sort((left, right) => sortAcademicTermsDescending(left.term, right.term)), [rows]);
    const columns = useMemo<ColumnDef<GradeRow>[]>(() => [
        { accessorKey: 'code', header: 'รหัสวิชา', size: 100, meta: { compactSize: 72 } },
        { accessorKey: 'subject', header: 'รายวิชา', size: 280, meta: { compactSize: 168 }, cell: ({ getValue }) => <span className="font-bold text-slate-950">{getValue<string>()}</span> },
        { accessorKey: 'credits', header: 'หน่วยกิต', size: 92, meta: { compactSize: 58, compactTextAlign: 'center' } },
        { accessorKey: 'grade', header: 'ผลการเรียน', size: 124, meta: { compactSize: 70, compactHeader: 'เกรด', compactTextAlign: 'center' }, cell: ({ getValue }) => { const value = getValue<string>(); const numeric = Number(value); const tone: StatusTone = value?.trim() && Number.isFinite(numeric) ? (numeric >= 3 ? 'success' : numeric >= 1.5 ? 'warning' : 'danger') : 'neutral'; return <StatusBadge tone={tone} showDot={false}>{value || '-'}</StatusBadge>; } },
        { accessorKey: 'term', header: 'ภาคเรียน', size: 104, meta: { compactSize: 68, compactTextAlign: 'center' } },
    ], []);

    return (
        <div>
            <PageHeader title="ผลการเรียนของฉัน" description="ดูเกรด หน่วยกิต และความก้าวหน้ารายภาคเรียนได้ในหน้าจอเดียว" icon={ChartLineUp} category="ความก้าวหน้าการเรียน" />
            <div className="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                <StatTile label={term ? `GPA ${term}` : 'GPAX'} value={selectedSummary.gpa === null ? '-' : selectedSummary.gpa.toFixed(2)} detail={term ? 'เกรดเฉลี่ยของภาคเรียนที่เลือก' : 'เกรดเฉลี่ยสะสมทุกภาคเรียน'} icon={ChartLineUp} />
                <StatTile label={term ? 'หน่วยกิตที่ผ่านในเทอม' : 'หน่วยกิตสะสม'} value={selectedSummary.earned} detail="รายวิชาที่ผ่านแล้ว" icon={BookOpenText} tone="sky" />
                <StatTile label="หน่วยกิตวิชาบังคับ" value={selectedSummary.compulsory} detail={term ? `ภาคเรียน ${term}` : 'วิชาบังคับที่ผ่านแล้ว'} icon={BookOpenText} tone="amber" />
                <StatTile label="หน่วยกิตวิชาเลือก" value={selectedSummary.elective} detail={term ? `ภาคเรียน ${term}` : 'วิชาเลือกที่ผ่านแล้ว'} icon={Sparkle} tone="rose" />
                <StatTile label="รายวิชาที่ผ่าน" value={selectedSummary.passed} detail={`จาก ${selectedSummary.total} รายการ${term ? ` ใน ${term}` : ''}`} icon={CheckCircle} tone="amber" />
            </div>
            {termSummaries.length > 0 && <Panel className="mb-5" title="GPA รายภาคเรียน" description={`GPAX สะสมทุกภาคเรียน ${cumulativeSummary.gpa === null ? '-' : cumulativeSummary.gpa.toFixed(2)}`}>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                    {termSummaries.map((item) => <button key={item.term} type="button" onClick={() => setTerm(item.term)} className={`rounded-2xl border p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md ${term === item.term ? 'border-brand-400 bg-brand-50 ring-2 ring-brand-100' : 'border-slate-200 bg-white'}`}>
                        <p className="text-xs font-bold text-slate-500">ภาคเรียน {item.term}</p>
                        <p className="mt-1 text-2xl font-black tabular-nums text-brand-900">GPA {item.gpa === null ? '-' : item.gpa.toFixed(2)}</p>
                        <p className="mt-2 text-xs text-slate-600">ผ่าน {item.passed}/{item.total} วิชา · {item.earned} หน่วยกิต</p>
                    </button>)}
                </div>
            </Panel>}
            <Panel title="ผลการเรียนรายวิชา" action={(
                <label className="flex items-center gap-2 text-sm font-bold text-slate-700">
                    <span>ภาคเรียน</span>
                    <select value={term} onChange={(event) => setTerm(event.target.value)} className="h-10 rounded-xl border border-slate-300 bg-white px-3 text-sm">
                        <option value="">ทุกภาคเรียน</option>
                        {terms.map((item) => <option key={item} value={item}>{item}</option>)}
                    </select>
                </label>
            )}>
                {grades.isPending && <QuerySkeleton />}
                {grades.isError && <QueryError onRetry={() => grades.refetch()} />}
                {grades.data && <DataTable data={filteredRows} columns={columns} responsiveMode="compact-table" emptyTitle="ไม่พบข้อมูลผลการเรียน" emptyDescription="ยังไม่มีข้อมูลเกรดในภาคเรียนที่เลือก" />}
            </Panel>
        </div>
    );
}

type LearningProfile = {
    name: string;
    code: string;
    level: string;
    group: string;
    advisor: string;
    currentTerm: string;
    nextMeeting: string;
    social?: StudentSocial;
};

const demoLearningProfile: LearningProfile = {
    name: 'ณัฐชา ศรีสวัสดิ์',
    code: 'SENA-670142',
    level: 'มัธยมศึกษาตอนปลาย',
    group: 'กลุ่มวันอาทิตย์ 1',
    advisor: 'ครูสุภาวดี รักษ์เรียน',
    currentTerm: '1/2569',
    nextMeeting: 'อาทิตย์ 19 ก.ค. เวลา 09:00 น.',
    social: {
        facebook_url: 'https://facebook.com/nattacha.srisawat',
        facebook_raw: 'https://facebook.com/nattacha.srisawat',
        line_id: 'nattacha_sena',
        line_url: 'https://line.me/ti/p/~nattacha_sena',
    },
};

export function MyLearningPage() {
    const logout = useLogout();
    const [editingSocial, setEditingSocial] = useState(false);
    const profile = useQuery({ queryKey: ['my-learning'], queryFn: ({ signal }) => getFeatureDataWithDemo<LearningProfile>('/api/v1/my-learning', demoLearningProfile, signal) });
    if (profile.isPending) return <QuerySkeleton rows={6} />;
    if (profile.isError) return <QueryError onRetry={() => profile.refetch()} />;
    const data = profile.data.data;
    return (
        <div>
            <PageHeader title={`ข้อมูลการเรียนของ ${data.name}`} description="ตรวจข้อมูลประจำตัว กลุ่มเรียน และช่องทางติดต่อของคุณ" icon={Student} category={data.code} />
            <div className="grid gap-5 lg:grid-cols-[1fr_0.8fr]">
                <div className="space-y-5">
                    <Panel title="ข้อมูลภาคเรียนปัจจุบัน">
                        <dl className="grid gap-4 sm:grid-cols-2">
                            {[["ระดับการศึกษา", data.level], ["กลุ่มเรียน", data.group], ["ครูที่ปรึกษา", data.advisor], ["ภาคเรียน", data.currentTerm]].map(([label, value]) => (
                                <div key={label} className="rounded-2xl bg-slate-50 p-4"><dt className="text-xs font-bold text-slate-500">{label}</dt><dd className="mt-1 font-bold text-slate-900">{value}</dd></div>
                            ))}
                        </dl>
                    </Panel>

                    <Panel
                        title="ช่องทางติดต่อโซเชียล (Facebook & LINE)"
                        description="เพิ่มหรือแก้ไขช่องทางติดต่อเพื่อให้ครูและเพื่อนร่วมกลุ่มติดต่อได้สะดวกรวดเร็ว"
                        action={(
                            <button
                                type="button"
                                onClick={() => setEditingSocial(true)}
                                className="inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-bold text-brand-800 hover:bg-brand-100 active:scale-[0.98]"
                            >
                                <PencilSimple size={15} weight="bold" />
                                <span>{data.social?.facebook_url || data.social?.line_id ? 'แก้ไข Facebook & LINE' : '+ เพิ่ม Facebook & LINE'}</span>
                            </button>
                        )}
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="min-w-0 rounded-2xl border border-blue-100 bg-blue-50/70 p-4">
                                <div className="flex items-center justify-between text-xs font-bold text-[#1877F2]">
                                    <span className="flex items-center gap-1.5"><FacebookIcon className="size-4" /> Facebook</span>
                                    {data.social?.facebook_url && (
                                        <a href={data.social.facebook_url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-[#1877F2] hover:underline">
                                            <span>เปิดโปรไฟล์</span> <ArrowSquareOut size={13} weight="bold" />
                                        </a>
                                    )}
                                </div>
                                <p className="mt-1.5 break-words font-bold text-slate-950">
                                    {data.social?.facebook_raw || data.social?.facebook_url || <span className="font-normal text-slate-400">ยังไม่ได้ระบุ</span>}
                                </p>
                            </div>

                            <div className="min-w-0 rounded-2xl border border-emerald-100 bg-emerald-50/70 p-4">
                                <div className="flex items-center justify-between text-xs font-bold text-[#059639]">
                                    <span className="flex items-center gap-1.5"><LineIcon className="size-4" /> LINE</span>
                                    {(data.social?.line_url || data.social?.line_id) && (
                                        <a href={data.social.line_url ?? `https://line.me/ti/p/~${data.social.line_id}`} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 text-xs font-bold text-[#059639] hover:underline">
                                            <span>เปิด LINE</span> <ArrowSquareOut size={13} weight="bold" />
                                        </a>
                                    )}
                                </div>
                                <p className="mt-1.5 break-words font-bold text-slate-950">
                                    {data.social?.line_id ? (
                                        <span className="font-mono">{data.social.line_id}</span>
                                    ) : (
                                        <span className="font-normal text-slate-400">ยังไม่ได้ระบุ</span>
                                    )}
                                </p>
                            </div>
                        </div>
                    </Panel>
                </div>

                <div className="space-y-5">
                    <Panel title="นัดหมายถัดไป" className="border-amber-200 bg-amber-50">
                        <CalendarCheck size={30} weight="duotone" className="text-amber-800" />
                        <p className="mt-4 text-lg font-bold text-slate-950">วันพบกลุ่ม</p>
                        <p className="mt-1 text-sm leading-6 text-slate-700">{data.nextMeeting}</p>
                        <Link to="/learning/calendar" className="mt-5 inline-flex whitespace-nowrap rounded-full bg-amber-800 px-5 py-2.5 text-sm font-bold text-white hover:bg-amber-900 active:scale-[0.98]">ดูปฏิทิน</Link>
                    </Panel>

                    <Panel title="บัญชีผู้ใช้งาน" description="จัดการโปรไฟล์และความปลอดภัยของบัญชี">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p className="text-sm font-black text-slate-900">{data.name}</p>
                                <p className="text-xs text-slate-500">รหัสนักศึกษา: {data.code}</p>
                            </div>
                            <button
                                type="button"
                                disabled={logout.isPending}
                                onClick={() => logout.mutate()}
                                className="inline-flex items-center justify-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100 disabled:opacity-60 active:scale-[0.98]"
                            >
                                <SignOut size={16} />
                                <span>{logout.isPending ? 'กำลังออกจากระบบ...' : 'ออกจากระบบ'}</span>
                            </button>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3">
                            <Link to="/settings/profile" className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50 active:scale-[0.98]">
                                <User size={15} />
                                <span>แก้ไขโปรไฟล์</span>
                            </Link>
                            <Link to="/settings/appearance" className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50 active:scale-[0.98]">
                                <PaintBrush size={15} />
                                <span>รูปแบบการแสดงผล</span>
                            </Link>
                        </div>
                    </Panel>
                </div>
            </div>
            {editingSocial && (
                <StudentSocialModal
                    student={{ code: data.code, name: data.name, social: data.social }}
                    onClose={() => setEditingSocial(false)}
                    onSaved={() => profile.refetch()}
                />
            )}
        </div>
    );
}

type AchievementRow = { term: string; group?: string; item: string; result: string; note: string; hours?: number; score?: number | null };

const achievementConfig = {
    kpch: {
        title: 'กิจกรรม กพช.', description: 'ติดตามชั่วโมงกิจกรรมและรายการที่ผ่านการรับรองแล้ว', icon: Sparkle,
        data: [{ term: '1/2569', item: 'จิตอาสาพัฒนาศูนย์การเรียน', result: '12 ชั่วโมง', note: 'รับรองแล้ว' }, { term: '2/2568', item: 'โครงการอ่านหนังสือให้น้อง', result: '16 ชั่วโมง', note: 'รับรองแล้ว' }],
        endpoint: '/api/v1/kpch',
    },
    moral: {
        title: 'ผลประเมินคุณธรรม', description: 'ดูผลประเมินรายภาคเรียนและหัวข้อที่ควรพัฒนาต่อ', icon: Heart,
        data: [{ term: '1/2569', item: 'ความรับผิดชอบ', result: 'ดีมาก', note: 'ผ่าน' }, { term: '1/2569', item: 'ความซื่อสัตย์', result: 'ดีมาก', note: 'ผ่าน' }, { term: '1/2569', item: 'จิตอาสา', result: 'ดี', note: 'ผ่าน' }],
        endpoint: '/api/v1/moral',
    },
};

export function AchievementPage({ kind }: { kind: keyof typeof achievementConfig }) {
    const { role } = useDemoRole();

    return role === 'student' ? <StudentAchievementPage kind={kind} /> : <StaffStudentMetricPage kind={kind} />;
}

function StudentAchievementPage({ kind }: { kind: keyof typeof achievementConfig }) {
    const config = achievementConfig[kind];
    const [term, setTerm] = useState('');
    const [selectedAchievement, setSelectedAchievement] = useState<AchievementRow | null>(null);
    const query = useQuery({ queryKey: [kind], queryFn: ({ signal }) => getFeatureDataWithDemo<AchievementRow[]>(config.endpoint, config.data, signal) });
    const rows = query.data?.data ?? [];
    const terms = useMemo(() => Array.from(new Set(rows.map((row) => row.term).filter(Boolean))).sort(sortAcademicTermsDescending), [rows]);
    const filteredRows = useMemo(() => term ? rows.filter((row) => row.term === term) : rows, [rows, term]);
    const latestTerm = terms[0] ?? '-';
    const totalHours = rows.reduce((sum, row) => sum + (row.hours ?? (Number.parseFloat(row.result) || 0)), 0);
    const latestMoralRows = rows.filter((row) => row.term === latestTerm && row.score !== null && row.score !== undefined);
    const moralAverage = latestMoralRows.length > 0 ? latestMoralRows.reduce((sum, row) => sum + Number(row.score), 0) / latestMoralRows.length : null;
    const moralLabel = moralAverage === null ? 'ยังไม่มีผล' : moralAverage >= 90 ? 'ดีมาก' : moralAverage >= 70 ? 'ดี' : moralAverage >= 50 ? 'พอใช้' : 'ปรับปรุง';
    const columns = useMemo<ColumnDef<AchievementRow>[]>(() => [
        { accessorKey: 'term', header: 'ภาคเรียน', size: 104, meta: { compactSize: 68, compactTextAlign: 'center' } },
        ...(kind === 'moral' ? [{ accessorKey: 'group', header: 'หมวดคุณธรรม', size: 180, meta: { compactSize: 105 } } as ColumnDef<AchievementRow>] : []),
        { accessorKey: 'item', header: 'รายการ', size: 300, meta: { compactSize: kind === 'moral' ? 148 : 178 }, cell: ({ getValue }) => <span className="font-bold text-slate-950">{getValue<string>()}</span> },
        { accessorKey: 'result', header: kind === 'kpch' ? 'ชั่วโมง' : 'คะแนน', size: 112, meta: { compactSize: 62, compactTextAlign: 'center' } },
        { accessorKey: 'note', header: 'ผลประเมิน', size: 136, meta: { compactSize: 70, compactHeader: 'ผล', compactTextAlign: 'center' }, cell: ({ getValue }) => { const value = getValue<string>(); return <StatusBadge tone={value === 'ปรับปรุง' ? 'danger' : value === 'พอใช้' ? 'warning' : 'success'}>{value}</StatusBadge>; } },
        { id: 'details', header: 'รายละเอียด', size: 116, meta: { compactSize: 36, compactTextAlign: 'center' }, enableSorting: false, cell: ({ row }) => <button type="button" onClick={() => setSelectedAchievement(row.original)} className="responsive-table-action inline-flex items-center gap-2 whitespace-nowrap rounded-xl border border-brand-200 bg-brand-50 px-3 py-2 text-sm font-bold text-brand-800 hover:bg-brand-100 active:scale-[0.98]" aria-label={`ดูรายละเอียด ${row.original.item}`}><EyeViewIcon size={18} /> <span>เปิดดู</span></button> },
    ], [kind]);
    return (
        <div>
            <PageHeader title={config.title} description={config.description} icon={config.icon} category="ข้อมูลนักศึกษา" />
            <div className="mb-5 grid gap-3 sm:grid-cols-2">
                {kind === 'kpch' ? (
                    <>
                        <StatTile label="ชั่วโมงสะสม" value={Number(totalHours.toFixed(1))} detail="เกณฑ์ผ่าน 200 ชั่วโมง" icon={ClockCounterClockwise} tone="amber" />
                        <StatTile label="กิจกรรมทั้งหมด" value={rows.length} detail={`คงเหลือ ${Math.max(0, Number((200 - totalHours).toFixed(1)))} ชั่วโมง`} icon={CheckCircle} />
                    </>
                ) : (
                    <>
                        <StatTile label="ผลล่าสุด" value={moralLabel} detail={`ภาคเรียน ${latestTerm}`} icon={Heart} tone="rose" />
                        <StatTile label="ตัวชี้วัด" value={latestMoralRows.length} detail={`คะแนนเฉลี่ย ${moralAverage === null ? '-' : moralAverage.toFixed(2)}`} icon={CheckCircle} />
                    </>
                )}
            </div>
            <Panel title="ประวัติรายภาคเรียน" action={(
                <label className="flex items-center gap-2 text-sm font-bold text-slate-700"><span>ภาคเรียน</span><select value={term} onChange={(event) => setTerm(event.target.value)} className="h-10 rounded-xl border border-slate-300 bg-white px-3 text-sm"><option value="">ทุกภาคเรียน</option>{terms.map((item) => <option key={item} value={item}>{item}</option>)}</select></label>
            )}>
                {query.isPending && <QuerySkeleton />}
                {query.isError && <QueryError onRetry={() => query.refetch()} />}
                {query.data && <DataTable data={filteredRows} columns={columns} responsiveMode="compact-table" emptyTitle="ไม่พบข้อมูล" emptyDescription="ยังไม่มีข้อมูลจากระบบต้นทางในภาคเรียนที่เลือก" />}
            </Panel>
            {selectedAchievement && <DetailDialog title={selectedAchievement.item} description={kind === 'kpch' ? 'รายละเอียดกิจกรรม กพช.' : 'รายละเอียดตัวชี้วัดคุณธรรม'} onClose={() => setSelectedAchievement(null)} items={[
                { label: 'ภาคเรียน', value: selectedAchievement.term },
                ...(kind === 'moral' ? [{ label: 'หมวดคุณธรรม', value: selectedAchievement.group ?? '-' }] : [{ label: 'ประเภทกิจกรรม', value: 'กิจกรรม กพช.' }]),
                { label: kind === 'kpch' ? 'จำนวนชั่วโมง' : 'คะแนน', value: selectedAchievement.result },
                { label: 'ผลประเมิน', value: selectedAchievement.note },
            ]} />}
        </div>
    );
}

type MetricKind = 'grades' | 'kpch' | 'moral';
type StaffMetricStudent = {
    code: string;
    name: string;
    level: string;
    levelId?: string;
    group: string;
    groupCode: string;
    gpax: number;
    termGpa?: number | null;
    creditsEarned: number;
    creditsRequired: number;
    kpchHours: number;
    moralResult: string;
};

function StaffAcademicDetailDialog({ kind, student, term = '', initialGradeTerm, onClose }: {
    kind: MetricKind;
    student: StaffMetricStudent;
    term?: string;
    initialGradeTerm?: string;
    onClose: () => void;
}) {
    const context = new URLSearchParams({ level: student.levelId || student.level, ...(term ? { term } : {}) }).toString();
    const district = useSelectedDistrictId();
    const [gradeTerm, setGradeTerm] = useState(initialGradeTerm ?? term);
    const grades = useQuery({
        queryKey: ['staff-student-grades', district, student.code, context],
        queryFn: ({ signal }) => getFeatureDataWithDemo<{ items: StaffGradeDetailRow[]; summary: StaffGradeSummary }>(`/api/v1/students/${encodeURIComponent(student.code)}/grades?${context}`, { items: [], summary: { gpax: null, earned_credits: 0, compulsory_credits: 0, elective_credits: 0, graded_credits: 0, registered_subjects: 0, passed_subjects: 0, term_summaries: [] } }, signal),
        enabled: kind === 'grades',
    });
    const kpch = useQuery({
        queryKey: ['staff-student-kpch', district, student.code, student.level, term],
        queryFn: ({ signal }) => getFeatureDataWithDemo<{ items: KpchDetailRow[]; summary: { total_hours: number; target_hours: number; remaining_hours: number; activity_count: number } }>(`/api/v1/students/${encodeURIComponent(student.code)}/kpch?${context}`, { items: [], summary: { total_hours: 0, target_hours: 200, remaining_hours: 200, activity_count: 0 } }, signal),
        enabled: kind === 'kpch',
    });
    const moral = useQuery({
        queryKey: ['staff-student-moral', district, student.code, student.level, term],
        queryFn: ({ signal }) => getFeatureDataWithDemo<{ items: MoralDetailAssessment[]; summary: { latest_result: string | null; latest_term: string | null; latest_score: number | null } }>(`/api/v1/students/${encodeURIComponent(student.code)}/moral?${context}`, { items: [], summary: { latest_result: null, latest_term: null, latest_score: null } }, signal),
        enabled: kind === 'moral',
    });
    const moralRows = useMemo<MoralDetailRow[]>(() => (moral.data?.data.items ?? []).flatMap((assessment) => assessment.categories.flatMap((category) => category.items.map((item, index) => ({
        id: `${assessment.term}-${category.name}-${index}`,
        term: assessment.term,
        group: category.name,
        item: item.label,
        score: item.score,
        result: item.score === null ? 'ไม่มีผลประเมิน' : item.score >= 90 ? 'ดีมาก' : item.score >= 70 ? 'ดี' : item.score >= 50 ? 'พอใช้' : 'ปรับปรุง',
        assessmentResult: assessment.summary.result,
    })))), [moral.data]);
    const gradeRows = grades.data?.data.items ?? [];
    const filteredGradeRows = useMemo(() => gradeTerm === '' ? gradeRows : gradeRows.filter((row) => row.term === gradeTerm), [gradeRows, gradeTerm]);
    const summary = grades.data?.data.summary;
    const selected = summary?.term_summaries.find((item) => item.term === gradeTerm);
    const summarizeSelectedTerm = initialGradeTerm !== undefined && gradeTerm !== '';
    const gradeSummaryTerm = initialGradeTerm === undefined ? term : gradeTerm;
    const gradeTotals = summarizeSelectedTerm ? selected : summary;
    const gradeAverage = summarizeSelectedTerm ? selected?.gpa : summary?.gpax;
    const subjectColumns = useMemo<ColumnDef<StaffGradeDetailRow>[]>(() => [
        { id: 'code', accessorFn: (row) => row.subject.code, header: 'รหัสวิชา', size: 100, meta: { compactSize: 72 } },
        { id: 'name', accessorFn: (row) => row.subject.name, header: 'รายวิชา', size: 280, meta: { compactSize: 150 }, cell: ({ getValue }) => <span className="font-bold text-slate-950">{getValue<string>()}</span> },
        { accessorKey: 'term', header: 'ภาคเรียน', size: 104, meta: { compactSize: 68, compactTextAlign: 'center' } },
        { id: 'credits', accessorFn: (row) => row.subject.credits, header: 'หน่วยกิต', size: 84, meta: { compactSize: 52, compactTextAlign: 'center' } },
        { id: 'method', accessorFn: (row) => row.learning_method, header: 'วิธีเรียน', size: 96, meta: { compactSize: 64, compactTextAlign: 'center' }, cell: ({ getValue }) => getValue<string | null>() || '-' },
        { id: 'coursework', accessorFn: (row) => row.coursework_score, header: 'คะแนนเก็บ', size: 100, meta: { compactSize: 60, compactHeader: 'เก็บ', compactTextAlign: 'center' }, cell: ({ getValue }) => { const val = getValue<number | null | undefined>(); return val !== null && val !== undefined ? <span className="font-mono font-bold text-sky-900">{val}</span> : '-'; } },
        { id: 'final', accessorFn: (row) => row.final_exam_score, header: 'ปลายภาค', size: 100, meta: { compactSize: 60, compactHeader: 'ปลาย', compactTextAlign: 'center' }, cell: ({ getValue }) => { const val = getValue<number | null | undefined>(); return val !== null && val !== undefined ? <span className="font-mono font-bold text-amber-900">{val}</span> : '-'; } },
        { id: 'total', accessorFn: (row) => row.total_score, header: 'รวม', size: 88, meta: { compactSize: 52, compactTextAlign: 'center' }, cell: ({ getValue }) => { const val = getValue<number | null | undefined>(); return val !== null && val !== undefined ? <span className="font-mono font-black text-brand-900">{val}</span> : '-'; } },
        { accessorKey: 'grade', header: 'ผลการเรียน', size: 110, meta: { compactSize: 64, compactHeader: 'เกรด', compactTextAlign: 'center' }, cell: ({ getValue, row }) => { const val = getValue<string | null>(); return <span className="inline-flex flex-wrap items-center justify-center gap-1"><span className="font-mono font-black text-slate-900">{val ?? 'รอผล'}</span>{row.original.is_remedial && <span className="rounded bg-amber-50 px-1 py-0.5 text-[10px] font-semibold leading-none text-amber-800" title="ผลการเรียนจากรายการสอบซ่อมใน ITW">ซ่อม</span>}</span>; } },
    ], []);
    const kpchColumns = useMemo<ColumnDef<KpchDetailRow>[]>(() => [
        { accessorKey: 'term', header: 'ภาคเรียน', size: 104, meta: { compactSize: 64, compactTextAlign: 'center' } },
        { accessorKey: 'name', header: 'กิจกรรม', size: 340, meta: { compactSize: 190 }, cell: ({ getValue }) => <span className="font-bold text-slate-950">{getValue<string>() || 'ไม่ระบุชื่อกิจกรรม'}</span> },
        { accessorKey: 'hours', header: 'ชั่วโมง', size: 120, meta: { compactSize: 64, compactTextAlign: 'center' }, cell: ({ getValue }) => <span className="font-black text-amber-700">{getValue<number>()} ชม.</span> },
        { accessorKey: 'category', header: 'ประเภท', size: 132, meta: { compactSize: 64, compactTextAlign: 'center' }, cell: ({ getValue }) => getValue<string>() === 'transfer' ? 'เทียบโอน' : 'กิจกรรม' },
    ], []);
    const moralColumns = useMemo<ColumnDef<MoralDetailRow>[]>(() => [
        { accessorKey: 'term', header: 'ภาคเรียน', size: 104, meta: { compactSize: 64, compactTextAlign: 'center' } },
        { accessorKey: 'group', header: 'หมวดคุณธรรม', size: 190, meta: { compactSize: 100, compactHeader: 'หมวด' } },
        { accessorKey: 'item', header: 'ตัวชี้วัด', size: 300, meta: { compactSize: 158 }, cell: ({ getValue }) => <span className="font-bold text-slate-950">{getValue<string>()}</span> },
        { accessorKey: 'score', header: 'คะแนน', size: 92, meta: { compactSize: 54, compactTextAlign: 'center' }, cell: ({ getValue }) => getValue<number | null>() ?? '-' },
        { accessorKey: 'result', header: 'ผลประเมิน', size: 132, meta: { compactSize: 68, compactHeader: 'ผล', compactTextAlign: 'center' }, cell: ({ getValue }) => { const value = getValue<string>(); return <StatusBadge tone={value === 'ปรับปรุง' ? 'danger' : value === 'พอใช้' ? 'warning' : value === 'ไม่มีผลประเมิน' ? 'neutral' : 'success'}>{value}</StatusBadge>; } },
    ], []);
    const query = kind === 'grades' ? grades : kind === 'kpch' ? kpch : moral;
    const title = kind === 'grades' ? 'รายละเอียดผลการเรียน' : kind === 'kpch' ? 'รายละเอียดกิจกรรม กพช.' : 'รายละเอียดคุณธรรม';

    useEffect(() => {
        const previousOverflow = document.body.style.overflow;
        const onKeyDown = (event: KeyboardEvent) => { if (event.key === 'Escape') onClose(); };
        document.body.style.overflow = 'hidden';
        window.addEventListener('keydown', onKeyDown);
        return () => { document.body.style.overflow = previousOverflow; window.removeEventListener('keydown', onKeyDown); };
    }, [onClose]);

    return <div className="fixed inset-0 z-[70] grid place-items-center p-3 sm:p-5" role="presentation">
        <button type="button" className="absolute inset-0 bg-slate-950/55" onClick={onClose} aria-label="ปิดรายละเอียด" />
        <section role="dialog" aria-modal="true" aria-labelledby="staff-academic-detail-title" className="relative max-h-[calc(100dvh-2rem)] w-full max-w-6xl overflow-y-auto rounded-2xl border border-slate-200 bg-white shadow-2xl shadow-slate-950/20">
            <header className="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-slate-100 bg-white px-5 py-4 sm:px-6">
                <div className="min-w-0"><h2 id="staff-academic-detail-title" className="text-xl font-black leading-8 text-slate-950">{title}</h2><p className="mt-1 text-sm leading-6 text-slate-600">{student.name} ({student.code})<br />{student.level} / {student.group}</p></div>
                <button type="button" onClick={onClose} autoFocus className="grid size-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-slate-600 hover:bg-slate-100 active:scale-[0.98]" aria-label="ปิดรายละเอียด"><X size={20} weight="bold" /></button>
            </header>
            <div className="p-4 sm:p-6">
                {query.isPending && <QuerySkeleton rows={6} />}
                {query.isError && <QueryError onRetry={() => query.refetch()} />}
                {kind === 'grades' && grades.data && <>
                    <div className="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6" aria-label="สรุปผลการเรียน">
                        <div className="rounded-xl bg-brand-50 px-3 py-2.5"><p className="text-[10px] font-bold text-brand-700">{gradeSummaryTerm ? `GPA ภาคเรียน ${gradeSummaryTerm}` : 'เกรดเฉลี่ยสะสม (GPAX)'}</p><p className="mt-0.5 text-xl font-black tabular-nums text-brand-950">{gradeAverage?.toFixed(2) ?? '-'}</p></div>
                        <div className="rounded-xl bg-sky-50 px-3 py-2.5"><p className="text-[10px] font-bold text-sky-700">วิชาที่ผ่าน</p><p className="mt-0.5 text-xl font-black tabular-nums text-sky-950">{gradeTotals?.passed_subjects ?? 0}<span className="ml-1 text-xs font-bold text-sky-700">/ {gradeTotals?.registered_subjects ?? 0}</span></p></div>
                        <div className="rounded-xl bg-amber-50 px-3 py-2.5"><p className="text-[10px] font-bold text-amber-700">หน่วยกิตที่ผ่าน</p><p className="mt-0.5 text-xl font-black tabular-nums text-amber-950">{gradeTotals?.earned_credits ?? 0}</p></div>
                        <div className="rounded-xl bg-teal-50 px-3 py-2.5"><p className="text-[10px] font-bold text-teal-700">หน่วยกิตวิชาบังคับ</p><p className="mt-0.5 text-xl font-black tabular-nums text-teal-950">{gradeTotals?.compulsory_credits ?? 0}</p></div>
                        <div className="rounded-xl bg-rose-50 px-3 py-2.5"><p className="text-[10px] font-bold text-rose-700">หน่วยกิตวิชาเลือก</p><p className="mt-0.5 text-xl font-black tabular-nums text-rose-950">{gradeTotals?.elective_credits ?? 0}</p></div>
                        <div className="rounded-xl bg-slate-100 px-3 py-2.5"><p className="text-[10px] font-bold text-slate-600">{gradeSummaryTerm ? 'หน่วยกิตคำนวณ GPA' : 'หน่วยกิตคำนวณ GPAX'}</p><p className="mt-0.5 text-xl font-black tabular-nums text-slate-950">{gradeTotals?.graded_credits ?? 0}</p></div>
                    </div>
                    {grades.data.data.summary.term_summaries.length > 0 && <div className="mb-4 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                            <div><p className="font-black text-slate-950">GPA รายภาคเรียน</p>{initialGradeTerm === undefined && <p className="text-xs text-slate-500">เลือกภาคเรียนเพื่อกรองรายวิชาในตาราง</p>}</div>
                            <label className="flex items-center gap-2 text-sm font-bold text-slate-700"><span>ภาคเรียน</span><select value={gradeTerm} onChange={(event) => setGradeTerm(event.target.value)} className="h-10 rounded-xl border border-slate-300 bg-white px-3 text-sm"><option value="">ทุกภาคเรียน</option>{gradeTerm && !selected && <option value={gradeTerm}>{gradeTerm}</option>}{grades.data.data.summary.term_summaries.map((item) => <option key={item.term} value={item.term}>{item.term}</option>)}</select></label>
                        </div>
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                            {grades.data.data.summary.term_summaries.map((item) => <button key={item.term} type="button" onClick={() => setGradeTerm(item.term)} className={`rounded-xl border px-3 py-3 text-left transition ${gradeTerm === item.term ? 'border-brand-400 bg-brand-50 ring-2 ring-brand-100' : 'border-slate-200 bg-white hover:border-brand-300'}`}><p className="text-xs font-bold text-slate-500">{item.term}</p><p className="mt-0.5 text-xl font-black tabular-nums text-brand-900">GPA {item.gpa === null ? '-' : Number(item.gpa).toFixed(2)}</p><p className="mt-1 text-[11px] text-slate-500">ผ่าน {item.passed_subjects}/{item.registered_subjects} วิชา · {item.earned_credits} หน่วยกิต</p></button>)}
                        </div>
                    </div>}
                    <DataTable data={filteredGradeRows} columns={subjectColumns} minWidth="wide" responsiveMode="compact-table" emptyTitle="ไม่พบผลการเรียน" emptyDescription={gradeTerm ? `ไม่พบผลการเรียนภาคเรียน ${gradeTerm}` : 'ยังไม่มีข้อมูลรายวิชาจากระบบต้นทาง'} />
                </>}
                {kind === 'kpch' && kpch.data && <DataTable data={kpch.data.data.items} columns={kpchColumns} minWidth="wide" responsiveMode="compact-table" emptyTitle="ไม่พบกิจกรรม กพช." emptyDescription="ยังไม่มีข้อมูลกิจกรรมจากระบบต้นทาง" />}
                {kind === 'moral' && moral.data && <DataTable data={moralRows} columns={moralColumns} minWidth="wide" responsiveMode="compact-table" emptyTitle="ไม่พบผลประเมินคุณธรรม" emptyDescription="ยังไม่มีผลประเมินจากระบบต้นทาง" />}
            </div>
        </section>
    </div>;
}

function StaffStudentMetricPage({ kind, semesterGpa = false }: { kind: MetricKind; semesterGpa?: boolean }) {
    const { role } = useDemoRole();
    const district = useSelectedDistrictId();
    const [search, setSearch] = useState('');
    const [level, setLevel] = useState('');
    const [group, setGroup] = useState('');
    const [term, setTerm] = useState('');
    const [kpchStatus, setKpchStatus] = useState('');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(25);
    const [filtersOpen, setFiltersOpen] = useState(true);
    const [selectedStudent, setSelectedStudent] = useState<StaffMetricStudent | null>(null);
    const deferredSearch = useDeferredValue(search);
    const canFilterGroups = role === 'teacher' || role === 'admin' || role === 'super_admin';
    useEffect(() => setPage(1), [deferredSearch, group, kpchStatus, level, perPage]);
    useEffect(() => { if (!canFilterGroups && group !== '') setGroup(''); }, [canFilterGroups, group]);
    const params = useMemo(() => {
        const query = new URLSearchParams({ page: String(page), per_page: String(perPage) });
        if (deferredSearch) query.set('search', deferredSearch);
        if (level) query.set('level', level);
        if (canFilterGroups && group) query.set('group', group);
        if (kind === 'kpch' && kpchStatus) query.set('kpch_status', kpchStatus);
        if (semesterGpa) {
            query.set('include_term_gpa', '1');
            if (term) query.set('term', term);
        }
        return query.toString();
    }, [canFilterGroups, deferredSearch, group, kind, kpchStatus, level, page, perPage, semesterGpa, term]);
    const directory = useQuery({
        queryKey: ['student-metric-directory', role, district, kind, params],
        queryFn: async ({ signal }) => {
            type ApiStudent = {
                code: string; full_name: string; level: { id: number; label: string }; group: { code: string; name: string };
                academic: { gpax: number; term_gpa?: number | null; credits_earned: number; credits_required: number; kpch_hours: number; moral_result: string };
            };
            const response = await getFeatureDataWithDemo<ApiStudent[]>(`/api/v1/students?${params}`, [], signal);
            const data: StaffMetricStudent[] = response.data.map((student) => ({
                code: student.code, name: student.full_name, level: student.level.label, levelId: String(student.level.id), group: student.group.name, groupCode: student.group.code,
                gpax: student.academic.gpax, termGpa: student.academic.term_gpa, creditsEarned: student.academic.credits_earned,
                creditsRequired: student.academic.credits_required, kpchHours: student.academic.kpch_hours, moralResult: student.academic.moral_result,
            }));
            return { data, meta: response.meta as unknown as StudentDirectoryMeta };
        },
        placeholderData: (previous, previousQuery) => previousQuery?.queryKey[1] === role && previousQuery?.queryKey[2] === district ? previous : undefined,
    });
    const pageRows = directory.data?.data ?? [];
    const meta = directory.data?.meta;
    const selectedTerm = semesterGpa ? meta?.selected_term ?? '' : '';
    const retainedGroupOptions = useRetainedFilterOptions(
        (meta?.filter_options.groups ?? []).map((option) => ({ value: String(option.value), label: option.label })),
        group,
    );
    const title = semesterGpa ? 'ผลการเรียนเฉลี่ยรายภาคเรียน' : kind === 'grades' ? 'ผลการเรียนและ GPAX นักศึกษา' : kind === 'kpch' ? 'กิจกรรม กพช. นักศึกษา' : 'ผลประเมินคุณธรรมนักศึกษา';
    const description = semesterGpa ? 'เลือกภาคเรียนเพื่อดู GPA และผลการเรียนรายคน' : kind === 'grades' ? 'ตรวจ GPAX และหน่วยกิตสะสม พร้อมเปิดดูรายวิชาและผลการเรียนรายคน' : kind === 'kpch' ? 'ตรวจชั่วโมงสะสม กพช. และผลตามเกณฑ์ 200 ชั่วโมง' : 'ตรวจผลคุณธรรมล่าสุดจากตัวชี้วัด 11 รายการของแต่ละคน';
    const columns = useMemo<ColumnDef<StaffMetricStudent>[]>(() => [
        { accessorKey: 'code', header: 'รหัสนักศึกษา', size: 125, cell: ({ getValue }) => <span className="font-mono text-xs">{getValue<string>()}</span> },
        { accessorKey: 'name', header: 'ชื่อ - สกุล', size: 210, cell: ({ row }) => <Link to={`/students/${encodeURIComponent(row.original.code)}${selectedTerm ? `?${new URLSearchParams({ term: selectedTerm, level: row.original.levelId ?? '' })}` : ''}`} title={row.original.name} className="block truncate text-[13px] font-medium text-slate-900 hover:text-brand-700">{row.original.name}</Link> },
        { accessorKey: 'level', header: 'ระดับชั้น', size: 95, meta: { exportFields: [{ header: 'ระดับชั้น', value: (row) => row.level }] }, cell: ({ getValue }) => <span title={getValue<string>()}>{shortEducationLevel(getValue<string>())}</span> },
        { accessorKey: 'group', header: 'กลุ่มเรียน', size: 220, meta: { exportFields: [{ header: 'กลุ่มเรียน', value: (row) => row.group }, { header: 'รหัสกลุ่มเรียน', value: (row) => row.groupCode }] }, cell: ({ row }) => <div className="min-w-0" title={`${row.original.group} · ${row.original.groupCode}`}><p className="truncate text-[13px]">{row.original.group}</p><p className="mt-0.5 font-mono text-[11px] text-slate-500">{row.original.groupCode}</p></div> },
        ...(kind === 'grades' ? [
            ...(semesterGpa ? [{ accessorKey: 'termGpa', header: selectedTerm ? `GPA ${selectedTerm}` : 'GPA รายภาคเรียน', size: 140, meta: { compactSize: 80, compactTextAlign: 'center' }, cell: ({ getValue }) => <span className="font-bold tabular-nums text-brand-800 sm:text-sm">{getValue<number | null | undefined>()?.toFixed(2) ?? '-'}</span> } as ColumnDef<StaffMetricStudent>] : []),
            { accessorKey: 'gpax', header: semesterGpa ? 'GPAX สะสม' : 'GPAX', size: 115, meta: { compactSize: semesterGpa ? 66 : 56, compactTextAlign: 'center' }, cell: ({ getValue }) => <span className="font-bold tabular-nums text-sky-700 sm:text-sm">{Number(getValue<number>()).toFixed(2)}</span> },
            { accessorKey: 'creditsEarned', header: 'หน่วยกิตสะสม', size: 150, meta: { compactSize: 72, compactHeader: 'หน่วยกิต', compactTextAlign: 'center' }, cell: ({ row }) => <span className="whitespace-nowrap font-semibold tabular-nums">{row.original.creditsEarned} / {row.original.creditsRequired}</span> },
        ] as ColumnDef<StaffMetricStudent>[] : kind === 'kpch' ? [
            { accessorKey: 'kpchHours', header: 'ชั่วโมงสะสม', size: 130, meta: { compactSize: 60, compactHeader: 'ชั่วโมง', compactTextAlign: 'center' }, cell: ({ getValue }) => <span className="font-bold tabular-nums text-amber-700 sm:text-sm">{getValue<number>()}</span> },
            { id: 'kpch_result', header: 'ผล กพช.', size: 160, meta: { compactSize: 84, compactHeader: 'ผล', compactTextAlign: 'center' }, cell: ({ row }) => <StatusBadge tone={row.original.kpchHours >= 200 ? 'success' : 'warning'}>{row.original.kpchHours >= 200 ? 'ผ่านเกณฑ์' : `ขาด ${Math.max(0, 200 - row.original.kpchHours)} ชม.`}</StatusBadge> },
        ] as ColumnDef<StaffMetricStudent>[] : [
            { accessorKey: 'moralResult', header: 'ผลคุณธรรมล่าสุด', size: 175, meta: { compactSize: 96, compactHeader: 'คุณธรรม', compactTextAlign: 'center' }, cell: ({ getValue }) => { const value = getValue<string>(); return <StatusBadge tone={value === 'ปรับปรุง' ? 'danger' : value === 'พอใช้' ? 'warning' : value === 'ยังไม่มีผลประเมิน' ? 'neutral' : 'success'}>{value}</StatusBadge>; } },
        ] as ColumnDef<StaffMetricStudent>[]),
        { id: 'details', header: 'รายละเอียด', size: 80, meta: { compactSize: 44, compactTextAlign: 'center' }, enableSorting: false, cell: ({ row }) => <button type="button" className="metric-detail-button" onClick={() => setSelectedStudent(row.original)} aria-label={`เปิดรายละเอียด ${row.original.name}`} title={`เปิดรายละเอียด ${row.original.name}`}><EyeViewIcon size={20} /><span className="sr-only">เปิดดู</span></button> },
    ], [kind, selectedTerm, semesterGpa]);
    const pagination = meta?.pagination;

    return (
        <div>
            <PageHeader title={title} description={description} icon={kind === 'grades' ? ChartLineUp : kind === 'kpch' ? Sparkle : Heart} category="ข้อมูลนักศึกษา" illustration actions={semesterGpa ? (
                <Field label="ภาคเรียน">
                    <Select value={term || selectedTerm} onChange={(_, data) => { setTerm(data.value); setPage(1); setSelectedStudent(null); }} size="large" disabled={!meta?.filter_options?.terms.length}>
                        {!meta?.filter_options?.terms.length && <option value="">ยังไม่มีภาคเรียน</option>}
                        {meta?.filter_options?.terms.map((option) => <option key={option.value} value={option.value}>{option.value}{option.value === meta.current_term ? ' (ล่าสุด)' : ''}</option>)}
                    </Select>
                </Field>
            ) : <StatusBadge tone="success">ข้อมูลจากระบบจริง</StatusBadge>} />
            <StatGrid columns={2}>
                <StatTile label="นักศึกษาที่พบ" value={pagination?.total ?? 0} unit="คน" detail="ตามขอบเขตและตัวกรอง" icon={Student} tone="sky" />
                <StatTile label="กลุ่มเรียน" value={meta?.summary.groups ?? 0} unit="กลุ่ม" detail="กลุ่มในผลลัพธ์ปัจจุบัน" icon={UsersThree} />
            </StatGrid>
            <Panel
                title="รายชื่อนักศึกษา"
                icon={UsersThree}
                description={pagination ? `แสดง ${pagination.from ?? 0}-${pagination.to ?? 0} จาก ${pagination.total} คน` : 'กำลังโหลดข้อมูล'}
                action={<div className="flex flex-wrap items-center gap-2"><FilterToggle expanded={filtersOpen} controls={`student-metric-${kind}-filters`} activeCount={[search, level, group, kpchStatus].filter(Boolean).length} onToggle={() => setFiltersOpen((open) => !open)} />{(search || level || group || kpchStatus) ? (
                    <Button type="button" aria-label="ล้างตัวกรอง" appearance="outline" onClick={() => { setSearch(''); setLevel(''); setGroup(''); setKpchStatus(''); setPage(1); }}>
                        ล้างตัวกรองทั้งหมด
                    </Button>
                ) : null}</div>}
            >
                <FilterGrid id={`student-metric-${kind}-filters`} open={filtersOpen} columns={kind === 'kpch' ? (canFilterGroups ? 4 : 3) : (canFilterGroups ? 3 : 2)}>
                    <Field label="ค้นหา"><Input value={search} onChange={(_, data) => setSearch(data.value)} contentBefore={<MagnifyingGlass size={18} aria-hidden="true" />} placeholder="ชื่อ รหัส หรือกลุ่ม" size="large" /></Field>
                    <Field label="ระดับการศึกษา"><Select value={level} onChange={(_, data) => setLevel(data.value)} size="large"><option value="">ทุกระดับ</option><option value="1">ประถมศึกษา</option><option value="2">มัธยมศึกษาตอนต้น</option><option value="3">มัธยมศึกษาตอนปลาย</option></Select></Field>
                    {canFilterGroups && <Field label="กลุ่มเรียน"><Select value={group} onChange={(_, data) => setGroup(data.value)} size="large"><option value="">{role === 'teacher' ? 'เฉพาะกลุ่มที่รับผิดชอบ' : 'ทุกกลุ่มเรียน'}</option>{retainedGroupOptions.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}</Select></Field>}
                    {kind === 'kpch' && <Field label="ผล กพช."><Select value={kpchStatus} onChange={(_, data) => setKpchStatus(data.value)} size="large"><option value="">ทั้งหมด</option><option value="complete">ครบ 200 ชั่วโมง</option><option value="incomplete">ไม่ครบ 200 ชั่วโมง</option></Select></Field>}
                </FilterGrid>
                {directory.isPending && <QuerySkeleton />}
                {directory.isError && <QueryError onRetry={() => directory.refetch()} />}
                {directory.data && <DataTable data={pageRows} columns={columns} pageSize={perPage} showPagination={false} minWidth="default" responsiveMode="cards" emptyTitle="ไม่พบข้อมูลนักศึกษา" emptyDescription="ลองเปลี่ยนคำค้น ระดับ หรือกลุ่มเรียน" />}
                {pagination && <Pagination currentPage={pagination.current_page} totalPages={pagination.last_page} totalItems={pagination.total} pageSize={perPage} itemLabel="คน" disabled={directory.isFetching} onPageChange={setPage} onPageSizeChange={setPerPage} />}
            </Panel>
            {selectedStudent && <StaffAcademicDetailDialog kind={kind} student={selectedStudent} initialGradeTerm={semesterGpa ? selectedTerm : undefined} onClose={() => setSelectedStudent(null)} />}
        </div>
    );
}
