import { useDataLoading } from '../../hooks/useDataLoading';
import { ExcelFileIcon } from '../../components/FileTypeIcon';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import {
    ArrowsClockwise,
    ArrowSquareOut,
    CheckCircle,
    Eye,
    MagnifyingGlass,
    Medal,
    PencilSimple,
    Plus,
    Prohibit,
    Trophy,
    UploadSimple,
    Users,
    X,
    Warning,
    BookOpen,
    FunnelSimple,
} from '@phosphor-icons/react';
import { useState, useMemo, useEffect } from 'react';
import { Link } from 'react-router-dom';
import Swal from 'sweetalert2';
import { PageHeader } from '../../components/PageHeader';
import { Panel } from '../../components/Panel';
import { Button, Card } from '../../components/MaterialUI';
import { StatusBadge } from '../../components/StatusBadge';
import { QuerySkeleton, QueryError, EmptyState } from '../../components/QueryState';
import { getFeatureData, sendFeatureData } from '../api';
import { downloadExcel } from '../../lib/excel';
import { apiGet } from '../../lib/api';
import { useSelectedDistrictId } from '../../lib/districtSelection';
import { useRetainedFilterOptions } from '../../lib/useRetainedFilterOptions';
import { StudentNnetScoreView } from './StudentNnetScoreView';
import { Pagination } from '../../components/Pagination';
import { collectRecordPages, reportSubjectHeaders, subjectCodesForRecord, subjectScoresForReport, type RecordPage } from './recordHelpers';

export interface NnetRecord {
    id: number;
    can_edit?: boolean;
    district_id: number;
    academic_year: string;
    round: number;
    education_level: number;
    education_level_label: string;
    seat_no: string | null;
    citizen_id: string;
    student_code: string | null;
    student_name: string;
    group_code: string | null;
    group_name: string | null;
    total_score: number | null;
    has_score: boolean;
    subject_codes: string[] | null;
    subject_names: Record<string, string> | null;
    subject_scores: Record<string, number | null> | null;
    subject_levels: Record<string, string> | null;
    notes: string | null;
    created_at: string;
    updated_at: string;
}

interface NnetSummary {
    total_students: number;
    scored_students: number;
    absent_students: number;
    average_total_score: number;
    max_total_score: number;
    min_total_score: number;
    max_subject_score?: number;
    max_subject_score_name?: string | null;
    max_subject_score_code?: string | null;
    best_subject: { code: string; name: string; avg: number } | null;
    subjects: Array<{
        code: string;
        name: string;
        average: number;
        max: number;
        min: number;
        percentage: number;
    }>;
}

const LEVEL_OPTIONS = [
    { value: 0, label: 'ทุกระดับชั้น' },
    { value: 1, label: 'ประถมศึกษา' },
    { value: 2, label: 'มัธยมศึกษาตอนต้น' },
    { value: 3, label: 'มัธยมศึกษาตอนปลาย' },
];

const STANDARD_SUBJECT_NAMES = [
    'ทักษะการเรียนรู้',
    'ความรู้พื้นฐาน',
    'การประกอบอาชีพ',
    'ทักษะการดำเนินชีวิต',
    'การพัฒนาสังคม',
];

type NnetViewer = { id: number; role: string; name: string; username: string; district_id: number | null; assigned_groups?: string[] };

export function NnetReportPage() {
    const district = useSelectedDistrictId();

    const meQuery = useQuery({
        queryKey: ['auth', 'me'],
        queryFn: ({ signal }) => apiGet<NnetViewer>('/api/v1/me', signal).then((res) => res.data),
        staleTime: 5 * 60_000,
    });

    if (meQuery.isError) return <QueryError onRetry={() => meQuery.refetch()} />;
    if (!meQuery.data) return <QuerySkeleton />;
    const viewer = meQuery.data;
    const scope = JSON.stringify([viewer.id, viewer.role, viewer.district_id, district, viewer.assigned_groups]);

    return <NnetReport key={scope} scope={scope} viewer={viewer} />;
}

function NnetReport({ scope, viewer }: { scope: string; viewer: NnetViewer }) {
    const { role } = viewer;
    const queryClient = useQueryClient();
    const isStudent = role === 'student';

    const studentProfileQuery = useQuery({
        queryKey: ['student', 'my-learning', 'profile', scope],
        queryFn: ({ signal }) => apiGet<{
            name: string;
            code: string;
            level: string;
            group: string;
            advisor?: string;
        }>('/api/v1/my-learning', signal).then((res) => res.data),
        enabled: isStudent,
        retry: false,
    });

    // Filters
    const [level, setLevel] = useState<number>(0); // Default to ทุกระดับชั้น
    const [year, setYear] = useState<string>('');
    const [round, setRound] = useState<number>(0);
    const [statusFilter, setStatusFilter] = useState<string>('');
    const [group, setGroup] = useState<string>('');
    const [search, setSearch] = useState<string>('');
    const [page, setPage] = useState(1);
    const [pageSize, setPageSize] = useState(50);
    const [isExporting, setIsExporting] = useState(false);
    useDataLoading(isExporting);
    const [isSaving, setIsSaving] = useState(false);
    useDataLoading(isSaving);
    useEffect(() => { setPage(1); }, [isStudent, level, year, round, statusFilter, group, search, pageSize]);

    const recordsPath = (requestedPage: number, size: number) => {
        const params = new URLSearchParams({ page: String(requestedPage), page_size: String(size) });
        if (!isStudent) {
            if (level > 0) params.set('education_level', String(level));
            if (year) params.set('academic_year', year);
            if (round > 0) params.set('round', String(round));
            if (statusFilter) params.set('status', statusFilter);
            if (group) params.set('group', group);
            if (search.trim()) params.set('search', search.trim());
        }
        return `/api/v1/nnet/records?${params.toString()}`;
    };

    // Modal States
    const [detailRecord, setDetailRecord] = useState<NnetRecord | null>(null);
    const detailScores = detailRecord ? subjectScoresForReport(detailRecord) : [];
    const [editingRecord, setEditingRecord] = useState<NnetRecord | null>(null);
    const [isAddModalOpen, setIsAddModalOpen] = useState<boolean>(false);

    // Form Draft for Add/Edit
    const [formDraft, setFormDraft] = useState({
        citizen_id: '',
        student_name: '',
        seat_no: '',
        student_code: '',
        group_name: '',
        education_level: 2,
        academic_year: '2569',
        round: 1,
        has_score: true,
        total_score: '',
        scores: ['', '', '', '', ''],
        notes: '',
    });

    // Queries
    const recordsQuery = useQuery({
        queryKey: ['nnet', 'records', scope, { level, year, round, statusFilter, group, search, page, pageSize }],
        queryFn: ({ signal }) => getFeatureData<RecordPage<NnetRecord> & {
            available_years: string[];
            available_groups: string[];
        }>(recordsPath(page, isStudent ? 500 : pageSize), signal).then((response) => response.data),
    });

    const summaryQuery = useQuery({
        queryKey: ['nnet', 'summary', scope, { level, year, round, group }],
        queryFn: ({ signal }) => {
            const params = new URLSearchParams();
            if (level > 0) params.set('education_level', String(level));
            if (year) params.set('academic_year', year);
            if (round > 0) params.set('round', String(round));
            if (group) params.set('group', group);

            return getFeatureData<NnetSummary>(`/api/v1/nnet/summary?${params.toString()}`, signal).then((res) => res.data);
        },
        enabled: !isStudent,
    });

    const items = recordsQuery.data?.items ?? [];
    const singleExam = level > 0 && !!year && round > 0;
    const summary = summaryQuery.data;
    const yearOptions = useRetainedFilterOptions(
        (recordsQuery.data?.available_years ?? []).map((value) => ({ value, label: value })),
        year,
    );
    const retainedGroupOptions = useRetainedFilterOptions(
        (recordsQuery.data?.available_groups ?? []).map((value) => ({ value, label: value })),
        group,
    );
    const activeFilterCount = [level > 0, year.trim() !== '', round > 0, statusFilter !== '', group !== '', search.trim() !== ''].filter(Boolean).length;
    const clearFilters = () => {
        setLevel(0);
        setYear('');
        setRound(0);
        setStatusFilter('');
        setGroup('');
        setSearch('');
    };

    const handleOpenAddModal = () => {
        setFormDraft({
            citizen_id: '',
            student_name: '',
            seat_no: '',
            student_code: '',
            group_name: '',
            education_level: level > 0 ? level : 2,
            academic_year: year || '2569',
            round: round > 0 ? round : 1,
            has_score: true,
            total_score: '',
            scores: ['', '', '', '', ''],
            notes: '',
        });
        setIsAddModalOpen(true);
    };

    const handleOpenEditModal = (record: NnetRecord) => {
        setEditingRecord(record);
        const subCodes = subjectCodesForRecord(record.education_level, record.subject_codes);
        const subScores = record.subject_scores || {};

        setFormDraft({
            citizen_id: record.citizen_id,
            student_name: record.student_name,
            seat_no: record.seat_no || '',
            student_code: record.student_code || '',
            group_name: record.group_name || '',
            education_level: record.education_level,
            academic_year: record.academic_year,
            round: record.round,
            has_score: record.has_score,
            total_score: record.total_score !== null ? String(record.total_score) : '',
            scores: subCodes.map((code) => (subScores[code] !== undefined && subScores[code] !== null ? String(subScores[code]) : '')),
            notes: record.notes || '',
        });
    };

    const handleSaveForm = async () => {
        if (isSaving) return;
        setIsSaving(true);
        try {
            if (!formDraft.citizen_id || formDraft.citizen_id.trim().length !== 13) {
                Swal.fire('ข้อผิดพลาด', 'กรุณาระบุเลขประจำตัวประชาชน 13 หลัก', 'warning');
                return;
            }
            if (!formDraft.student_name.trim()) {
                Swal.fire('ข้อผิดพลาด', 'กรุณาระบุชื่อ-สกุลนักศึกษา', 'warning');
                return;
            }

            const subjectCodes = subjectCodesForRecord(formDraft.education_level, editingRecord?.subject_codes);
            const subjectScores: Record<string, number | null> = {};
            subjectCodes.forEach((code, idx) => {
                const val = formDraft.scores[idx];
                subjectScores[code] = val !== '' && !isNaN(Number(val)) ? Number(val) : null;
            });

            const payload: any = {
                citizen_id: formDraft.citizen_id.trim(),
                student_name: formDraft.student_name.trim(),
                seat_no: formDraft.seat_no.trim() || null,
                student_code: formDraft.student_code.trim() || null,
                group_name: formDraft.group_name.trim() || null,
                education_level: formDraft.education_level,
                academic_year: formDraft.academic_year.trim(),
                round: formDraft.round,
                has_score: formDraft.has_score,
                total_score: formDraft.has_score && formDraft.total_score !== '' ? Number(formDraft.total_score) : null,
                subject_scores: subjectScores,
                subject_codes: subjectCodes,
                notes: formDraft.notes.trim() || null,
            };

            if (editingRecord) {
                await sendFeatureData(`/api/v1/nnet/records/${editingRecord.id}`, 'PUT', payload);
                Swal.fire('สำเร็จ', 'บันทึกการแก้ไขข้อมูลเรียบร้อยแล้ว', 'success');
                setEditingRecord(null);
            } else {
                await sendFeatureData('/api/v1/nnet/records', 'POST', payload);
                Swal.fire('สำเร็จ', 'เพิ่มข้อมูลนักศึกษาเรียบร้อยแล้ว', 'success');
                setIsAddModalOpen(false);
            }

            queryClient.invalidateQueries({ queryKey: ['nnet'] });
        } catch (err: any) {
            Swal.fire('เกิดข้อผิดพลาด', err.message || 'ไม่สามารถบันทึกข้อมูลได้', 'error');
        } finally {
            setIsSaving(false);
        }
    };

    const handleExportExcel = async () => {
        if (isExporting) return;
        setIsExporting(true);
        try {
            const districtId = window.localStorage.getItem('sena-district-id');
            const exportedItems = await collectRecordPages(async (requestedPage) => {
                if (districtId !== window.localStorage.getItem('sena-district-id')) throw new Error('อำเภอเปลี่ยนระหว่างส่งออก กรุณาลองใหม่');
                const response = await getFeatureData<RecordPage<NnetRecord>>(recordsPath(requestedPage, 500));
                return response.data;
            });
            if (districtId !== window.localStorage.getItem('sena-district-id')) throw new Error('อำเภอเปลี่ยนระหว่างส่งออก กรุณาลองใหม่');
            const items = exportedItems;
            if (items.length === 0) {
                Swal.fire('ไม่มีข้อมูล', 'ไม่พบข้อมูลที่ตรงกับตัวกรองสำหรับการส่งออก', 'info');
                return;
            }

            const levelLabel = LEVEL_OPTIONS.find((l) => l.value === level)?.label ?? 'ทุกระดับ';
            const subHeaders = reportSubjectHeaders(items, singleExam);

            const columns = [
                'ลำดับ',
                'ปีการศึกษา',
                'ครั้งที่',
                'เลขที่นั่งสอบ',
                'เลขประจำตัวประชาชน',
                'รหัสนักศึกษา',
                'ชื่อ - สกุล',
                'ระดับชั้น',
                'กลุ่มเรียน',
                'คะแนนรวม',
                ...subHeaders.map((c, i) => `${c} (${STANDARD_SUBJECT_NAMES[i] ?? c})`),
                'สถานะ',
            ];

            const rows = items.map((r, idx) => {
                return [
                    idx + 1,
                    r.academic_year,
                    r.round,
                    r.seat_no || '',
                    r.citizen_id,
                    r.student_code || '',
                    r.student_name,
                    r.education_level_label,
                    r.group_name || '',
                    r.has_score && r.total_score !== null ? r.total_score : '-',
                    ...subjectScoresForReport(r).map((score) => score ?? '-'),
                    r.has_score ? 'มีผลคะแนน' : 'ไม่มีคะแนน',
                ];
            });

            const groupSuffix = group ? `_${group}` : '';
            downloadExcel(`รายงานผล_N-NET_${levelLabel}_${year || 'ทุกปี'}_${round ? `ครั้งที่${round}` : 'ทุกครั้ง'}${groupSuffix}`, [
                {
                    name: 'ผลการทดสอบ N-NET',
                    columns,
                    rows,
                },
            ]);
        } catch (error) {
            Swal.fire('ส่งออกไม่สำเร็จ', error instanceof Error ? error.message : 'ไม่สามารถส่งออกข้อมูลได้', 'error');
        } finally {
            setIsExporting(false);
        }
    };

    if (isStudent) {
        return (
            <StudentNnetScoreView
                items={items}
                isLoading={recordsQuery.isLoading}
                isError={recordsQuery.isError}
                onRetry={() => recordsQuery.refetch()}
                studentProfile={studentProfileQuery.data}
                currentUserName={viewer.name}
                currentUserCode={viewer.username}
            />
        );
    }

    return (
        <div className="space-y-6">
            <PageHeader
                category="N-NET"
                title="รายงานผล N-NET"
                description="ภาพรวมผลสอบ พร้อมวิเคราะห์รายสาระและรายบุคคล"
                icon={Medal}
                actions={(
                    <div className="flex flex-wrap items-center gap-2">
                        <Link to="/n-net/import">
                            <Button appearance="subtle" icon={<UploadSimple size={18} />}>
                                นำเข้า N-NET จาก Excel
                            </Button>
                        </Link>
                        <Button
                            appearance="outline"
                            icon={<ExcelFileIcon size={18} />}
                            onClick={handleExportExcel}
                            disabled={items.length === 0 || isExporting}
                        >
                            {isExporting ? 'กำลังส่งออก...' : 'ส่งออก Excel'}
                        </Button>
                        <Button
                            appearance="primary"
                            icon={<Plus size={18} weight="bold" />}
                            onClick={handleOpenAddModal}
                        >
                            เพิ่มข้อมูลรายคน
                        </Button>
                    </div>
                )}
            />

            {/* Filter Bar */}
            <Panel
                title="ตัวกรองรายงาน N-NET"
                className="p-4"
                action={activeFilterCount > 0 ? (
                    <Button aria-label="ล้างตัวกรอง" appearance="outline" icon={<FunnelSimple size={18} weight="bold" />} onClick={clearFilters}>
                        ล้างตัวกรอง ({activeFilterCount})
                    </Button>
                ) : undefined}
            >
                <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 items-end">
                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">ระดับชั้น</label>
                        <select
                            value={level}
                            onChange={(e) => setLevel(Number(e.target.value))}
                            className="w-full rounded-xl border border-slate-300 p-2 text-sm bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none"
                        >
                            {LEVEL_OPTIONS.map((opt) => (
                                <option key={opt.value} value={opt.value}>
                                    {opt.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">ปีการศึกษา</label>
                        <select
                            aria-label="ปีการศึกษา"
                            value={year}
                            onChange={(e) => setYear(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 p-2 text-sm bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none"
                        >
                            <option value="">ทุกปีการศึกษา</option>
                            {yearOptions.map(({ value, label }) => <option key={value} value={value}>{label}</option>)}
                        </select>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">ครั้งที่</label>
                        <select
                            aria-label="ครั้งที่สอบ"
                            value={round}
                            onChange={(e) => setRound(Number(e.target.value))}
                            className="w-full rounded-xl border border-slate-300 p-2 text-sm bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none"
                        >
                            <option value={0}>ทุกครั้ง</option>
                            <option value={1}>ครั้งที่ 1</option>
                            <option value={2}>ครั้งที่ 2</option>
                        </select>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">กลุ่มเรียน</label>
                        <select
                            value={group}
                            onChange={(e) => setGroup(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 p-2 text-sm bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none"
                        >
                            <option value="">{role === 'teacher' ? 'เฉพาะกลุ่มที่รับผิดชอบ' : 'ทุกกลุ่มเรียน'}</option>
                            {retainedGroupOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">สถานะ</label>
                        <select
                            value={statusFilter}
                            onChange={(e) => setStatusFilter(e.target.value)}
                            className="w-full rounded-xl border border-slate-300 p-2 text-sm bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none"
                        >
                            <option value="">ทั้งหมด</option>
                            <option value="scored">มีผลคะแนน</option>
                            <option value="absent">ไม่มีคะแนน / ขาดสอบ</option>
                        </select>
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">ค้นหาผู้เรียน</label>
                        <div className="relative">
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="ชื่อ / เลขที่นั่ง / บัตร ปชช."
                                className="w-full rounded-xl border border-slate-300 p-2 pl-8 text-sm bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none"
                            />
                            <MagnifyingGlass size={16} className="absolute left-2.5 top-2.5 text-slate-400" />
                        </div>
                    </div>
                </div>
            </Panel>

            {/* Summary KPI Cards */}
            {summary && (
                <div className="grid gap-3.5 grid-cols-2 sm:grid-cols-3 lg:grid-cols-6">
                    <Card className="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <span className="text-xs font-bold text-slate-500">ผลสอบทั้งหมด</span>
                        <div className="my-2">
                            <div className="text-2xl lg:text-3xl font-black text-slate-900 font-mono">
                                {summary.total_students.toLocaleString('th-TH')}
                            </div>
                        </div>
                        <span className="text-xs text-slate-400">รายการ</span>
                    </Card>

                    <Card className="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <span className="text-xs font-bold text-emerald-600">มีผลคะแนน</span>
                        <div className="my-2">
                            <div className="text-2xl lg:text-3xl font-black text-emerald-600 font-mono">
                                {summary.scored_students.toLocaleString('th-TH')}
                            </div>
                        </div>
                        <span className="text-xs text-slate-400">
                            {summary.total_students > 0
                                ? `${Math.round((summary.scored_students / summary.total_students) * 100)}% ของทั้งหมด`
                                : 'รายการ'}
                        </span>
                    </Card>

                    <Card className="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <span className="text-xs font-bold text-amber-600">ไม่มีคะแนน</span>
                        <div className="my-2">
                            <div className="text-2xl lg:text-3xl font-black text-amber-600 font-mono">
                                {summary.absent_students.toLocaleString('th-TH')}
                            </div>
                        </div>
                        <span className="text-xs text-slate-400">รายการ</span>
                    </Card>

                    <Card className="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <span className="text-xs font-bold text-indigo-600">คะแนนเฉลี่ยรวม</span>
                        <div className="my-2">
                            <div className="text-2xl lg:text-3xl font-black text-indigo-600 font-mono">
                                {summary.average_total_score.toFixed(2)}
                            </div>
                        </div>
                        <span className="text-xs text-slate-400">
                            {level === 0 ? 'เฉลี่ยรวมทุกระดับชั้น' : `เฉลี่ย ${summary.subjects?.length ? `${summary.subjects.length} สาระ` : 'รายสาระ'}`}
                        </span>
                    </Card>

                    <Card className="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <div>
                            <span className="text-xs font-bold text-purple-600">คะแนนรวมสูงสุด</span>
                            <div className="my-2">
                                <div className="text-2xl lg:text-3xl font-black text-purple-600 font-mono">
                                    {summary.max_total_score.toFixed(2)}
                                </div>
                            </div>
                        </div>
                        <div className="text-xs space-y-1">
                            <div className="text-slate-400">
                                รายบุคคล (อันดับ 1)
                            </div>
                            {summary.max_subject_score !== undefined && summary.max_subject_score > 0 && (
                                <div
                                    className="text-purple-700 font-semibold text-xs bg-purple-50 border border-purple-100/80 px-2 py-1 rounded-lg"
                                    title={`คะแนนรายสาระสูงสุด: ${summary.max_subject_score.toFixed(2)} (${summary.max_subject_score_name || summary.max_subject_score_code || ''})`}
                                >
                                    <div>สาระสูงสุด {summary.max_subject_score.toFixed(2)}</div>
                                    {(summary.max_subject_score_name || summary.max_subject_score_code) && (
                                        <div className="text-[11px] font-normal text-purple-600 leading-tight">
                                            {summary.max_subject_score_code && summary.max_subject_score_name
                                                ? `${summary.max_subject_score_code} ${summary.max_subject_score_name}`
                                                : (summary.max_subject_score_name ?? summary.max_subject_score_code)}
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    </Card>

                    <Card className="p-4 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <div>
                            <span className="text-xs font-bold text-blue-600">สาระเฉลี่ยสูงสุด</span>
                            <div className="my-2">
                                <div className="text-2xl lg:text-3xl font-black text-blue-600 font-mono">
                                    {summary.best_subject?.code ?? '-'}
                                </div>
                            </div>
                        </div>
                        <div className="text-xs space-y-1">
                            <div className="text-slate-600 font-medium leading-tight">
                                {summary.best_subject?.name ?? '-'}
                            </div>
                            {summary.best_subject?.avg !== undefined && summary.best_subject.avg > 0 && (
                                <div className="text-blue-700 font-semibold text-xs bg-blue-50 border border-blue-100/80 px-2 py-1 rounded-lg">
                                    เฉลี่ย {summary.best_subject.avg.toFixed(2)} คะแนน
                                </div>
                            )}
                        </div>
                    </Card>
                </div>
            )}

            {/* Subject Average Breakdown */}
            {summary && summary.subjects && summary.subjects.length > 0 && (
                <Panel title="คะแนนเฉลี่ยจำแนกตามสาระการเรียนรู้" className="space-y-4">
                    <div className="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-5">
                        {summary.subjects.map((sub) => (
                            <div
                                key={sub.code}
                                className="p-4 rounded-2xl bg-slate-50/70 border border-slate-200/70 hover:bg-white hover:shadow-md transition-all duration-200 flex flex-col justify-between"
                            >
                                <div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-xs font-black px-2 py-0.5 rounded-md bg-indigo-100 text-indigo-700 font-mono">
                                            {sub.code}
                                        </span>
                                        <span className="text-xs text-slate-400 font-mono">
                                            สูงสุด {sub.max.toFixed(2)}
                                        </span>
                                    </div>
                                    <div className="text-sm font-bold text-slate-800 mt-2 line-clamp-1">
                                        {sub.name}
                                    </div>
                                    <div className="text-2xl font-black text-indigo-600 font-mono mt-1">
                                        {sub.average.toFixed(2)}
                                    </div>
                                </div>

                                <div className="mt-3">
                                    <div className="h-2 w-full bg-slate-200 rounded-full overflow-hidden">
                                        <div
                                            className="h-full bg-gradient-to-r from-indigo-500 to-purple-600 rounded-full transition-all duration-500"
                                            style={{ width: `${Math.max(0, Math.min(100, sub.percentage))}%` }}
                                        />
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </Panel>
            )}

            {/* Individual Results Table Panel */}
            <Panel
                title={`ผลรายบุคคล (${(recordsQuery.data?.total ?? 0).toLocaleString('th-TH')} รายการ)`}
                description={role === 'teacher'
                    ? 'แสดงผลสอบของกลุ่มที่รับผิดชอบตามทะเบียนล่าสุด นักศึกษาที่อยู่นอกทะเบียนภาคเรียนปัจจุบันดูคะแนนย้อนหลังได้อย่างเดียว'
                    : 'ข้อมูล N-NET สามารถเพิ่มและแก้ไขได้ แต่ระบบไม่อนุญาตให้ลบข้อมูลรายบุคคลหรือล้างข้อมูลทั้งชุด'}
                action={(
                    <div className="flex items-center gap-2">
                        <Button
                            appearance="subtle"
                            icon={<ArrowsClockwise size={16} />}
                            onClick={() => { void recordsQuery.refetch(); void summaryQuery.refetch(); }}
                        >
                            รีเฟรช
                        </Button>
                    </div>
                )}
            >
                {recordsQuery.isLoading ? (
                    <QuerySkeleton rows={8} />
                ) : recordsQuery.isError ? (
                    <QueryError onRetry={() => recordsQuery.refetch()} />
                ) : items.length === 0 ? (
                    <EmptyState
                        title="ไม่พบข้อมูลผลการทดสอบ N-NET"
                        description={role === 'teacher' && !viewer.assigned_groups?.length
                            ? 'ยังไม่ได้รับมอบหมายกลุ่มเรียน กรุณาติดต่อผู้ดูแลอำเภอ'
                            : activeFilterCount > 0 ? 'ลองล้างตัวกรองเพื่อดูผลสอบทุกปีและทุกครั้ง'
                            : role === 'teacher' ? 'ยังไม่มีผลสอบที่ตรงกับนักศึกษาในกลุ่มของคุณ กรุณาตรวจสอบทะเบียนและผลสอบกับผู้ดูแลอำเภอ'
                            : 'นำเข้าไฟล์ผลสอบ N-NET เพื่อเริ่มดูคะแนน'}
                        action={role !== 'teacher' && (
                            <Link to="/n-net/import">
                                <Button appearance="primary" icon={<UploadSimple size={18} />}>
                                    นำเข้าข้อมูล N-NET
                                </Button>
                            </Link>
                        )}
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border border-slate-200">
                        <table className="w-full text-left text-xs whitespace-nowrap">
                            <thead>
                                <tr className="bg-slate-50 border-b border-slate-200 text-slate-700 font-bold">
                                    <th className="p-3 text-center w-12">ลำดับ</th>
                                    <th className="p-3">ปีการศึกษา / ครั้งที่</th>
                                    <th className="p-3">เลขที่นั่งสอบ</th>
                                    <th className="p-3">เลขประจำตัวประชาชน</th>
                                    <th className="p-3">รหัสนักศึกษา</th>
                                    <th className="p-3">ชื่อ - สกุล</th>
                                    {level === 0 && <th className="p-3 text-center">ระดับชั้น</th>}
                                    <th className="p-3">กลุ่มเรียน</th>
                                    <th className="p-3 text-center font-bold text-indigo-700 bg-indigo-50/50">
                                        คะแนนรวม
                                    </th>
                                    {reportSubjectHeaders(items, singleExam).map((label, idx) => (
                                        <th key={label} className="p-3 text-center" title={STANDARD_SUBJECT_NAMES[idx]}>
                                            {label}
                                        </th>
                                    ))}
                                    <th className="p-3 text-center">สถานะ</th>
                                    <th className="p-3 text-center w-28">จัดการ</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {items.map((r, idx) => {
                                    return (
                                        <tr key={r.id} className="hover:bg-slate-50/70">
                                            <td className="p-3 text-center font-mono text-slate-500">
                                                {((recordsQuery.data?.current_page ?? 1) - 1) * (recordsQuery.data?.page_size ?? pageSize) + idx + 1}
                                            </td>
                                            <td className="p-3 text-slate-700">{r.academic_year} / {r.round}</td>
                                            <td className="p-3 font-mono text-slate-700">
                                                {r.seat_no || '-'}
                                            </td>
                                            <td className="p-3 font-mono text-slate-700">
                                                {r.citizen_id}
                                            </td>
                                            <td className="p-3">
                                                {r.student_code ? (
                                                    <span className="font-mono font-bold text-indigo-700">
                                                        {r.student_code}
                                                    </span>
                                                ) : (
                                                    <span className="text-slate-400 italic">ไม่พบรหัส นศ.</span>
                                                )}
                                            </td>
                                            <td className="p-3 font-bold text-slate-900">
                                                <button
                                                    type="button"
                                                    onClick={() => setDetailRecord(r)}
                                                    className="hover:underline text-left text-slate-900 hover:text-indigo-600"
                                                >
                                                    {r.student_name}
                                                </button>
                                            </td>
                                            {level === 0 && (
                                                <td className="p-3 text-center">
                                                    <span className="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">
                                                        {r.education_level_label}
                                                    </span>
                                                </td>
                                            )}
                                            <td className="p-3 text-slate-600 truncate max-w-xs">
                                                {r.group_name || '-'}
                                            </td>
                                            <td className="p-3 text-center font-bold text-indigo-700 bg-indigo-50/30 font-mono text-sm">
                                                {r.has_score && r.total_score !== null
                                                    ? r.total_score.toFixed(2)
                                                    : '-'}
                                            </td>
                                            {subjectScoresForReport(r).map((score, sIdx) => (
                                                <td key={`${r.id}-sub-${sIdx}`} className="p-3 text-center font-mono text-slate-700">
                                                    {score !== null ? Number(score).toFixed(2) : '-'}
                                                </td>
                                            ))}
                                            <td className="p-3 text-center">
                                                {r.has_score ? (
                                                    <StatusBadge tone="success">มีผลคะแนน</StatusBadge>
                                                ) : (
                                                    <StatusBadge tone="neutral">ไม่มีคะแนน</StatusBadge>
                                                )}
                                            </td>
                                            <td className="p-3 text-center">
                                                <div className="flex items-center justify-center gap-1">
                                                    <button
                                                        type="button"
                                                        onClick={() => setDetailRecord(r)}
                                                        className="p-1.5 rounded-lg text-slate-500 hover:text-indigo-600 hover:bg-indigo-50"
                                                        title="ดูรายละเอียด"
                                                    >
                                                        <Eye size={17} />
                                                    </button>
                                                    {r.can_edit !== false && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleOpenEditModal(r)}
                                                            className="p-1.5 rounded-lg text-slate-500 hover:text-blue-600 hover:bg-blue-50"
                                                            title="แก้ไขคะแนน"
                                                        >
                                                            <PencilSimple size={17} />
                                                        </button>
                                                    )}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                )}
            </Panel>

            {recordsQuery.data && <Pagination currentPage={recordsQuery.data.current_page} totalPages={recordsQuery.data.last_page} totalItems={recordsQuery.data.total} pageSize={recordsQuery.data.page_size} disabled={recordsQuery.isFetching} onPageChange={setPage} onPageSizeChange={setPageSize} pageSizeOptions={[25, 50, 100, 500]} />}

            {/* Modal: View Details */}
            {detailRecord && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-xl rounded-2xl bg-white p-6 shadow-xl space-y-5 animate-in fade-in zoom-in-95 duration-150">
                        <div className="flex items-start justify-between border-b border-slate-100 pb-3">
                            <div>
                                <h3 className="text-lg font-bold text-slate-900">
                                    รายละเอียดผลการทดสอบ N-NET
                                </h3>
                                <p className="text-xs text-slate-500">
                                    {detailRecord.education_level_label} • ปีการศึกษา {detailRecord.academic_year} ครั้งที่ {detailRecord.round}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => setDetailRecord(null)}
                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                            >
                                <X size={20} />
                            </button>
                        </div>

                        {/* Student Info Card */}
                        <div className="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2 text-xs">
                            <div className="grid grid-cols-2 gap-2">
                                <div>
                                    <span className="text-slate-500">ชื่อ - สกุล:</span>
                                    <strong className="block text-sm text-slate-900">{detailRecord.student_name}</strong>
                                </div>
                                <div>
                                    <span className="text-slate-500">เลขประจำตัวประชาชน:</span>
                                    <span className="block font-mono font-bold text-slate-800">{detailRecord.citizen_id}</span>
                                </div>
                                <div>
                                    <span className="text-slate-500">เลขที่นั่งสอบ:</span>
                                    <span className="block font-mono text-slate-800">{detailRecord.seat_no || '-'}</span>
                                </div>
                                <div>
                                    <span className="text-slate-500">รหัสนักศึกษา:</span>
                                    <span className="block font-mono font-bold text-indigo-700">{detailRecord.student_code || 'ยังไม่เชื่อมโยง'}</span>
                                </div>
                                <div className="col-span-2">
                                    <span className="text-slate-500">กลุ่มเรียน:</span>
                                    <span className="block text-slate-800">{detailRecord.group_name || '-'}</span>
                                </div>
                            </div>
                        </div>

                        {/* Scores Table */}
                        <div className="space-y-2">
                            <h4 className="text-xs font-bold text-slate-700">คะแนนรายสาระการเรียนรู้</h4>
                            <div className="overflow-hidden rounded-xl border border-slate-200">
                                <table className="w-full text-left text-xs">
                                    <thead>
                                        <tr className="bg-slate-50 border-b border-slate-200 font-bold text-slate-700">
                                            <th className="p-2.5">รหัสสาระ</th>
                                            <th className="p-2.5">ชื่อสาระ</th>
                                            <th className="p-2.5 text-center">คะแนน</th>
                                            <th className="p-2.5 text-center">ผลการประเมิน</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {subjectCodesForRecord(detailRecord.education_level, detailRecord.subject_codes).map((code, idx) => {
                                            const score = detailScores[idx];
                                            const level = detailRecord.subject_levels?.[code];
                                            const name = detailRecord.subject_names?.[code] ?? STANDARD_SUBJECT_NAMES[idx] ?? `สาระ ${code}`;
                                            return (
                                                <tr key={code}>
                                                    <td className="p-2.5 font-mono font-bold text-indigo-700">{code}</td>
                                                    <td className="p-2.5 text-slate-800">{name}</td>
                                                    <td className="p-2.5 text-center font-mono font-bold text-slate-900">
                                                        {score !== undefined && score !== null ? Number(score).toFixed(2) : '-'}
                                                    </td>
                                                    <td className="p-2.5 text-center">
                                                        {level ? (
                                                            <span className="px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700">
                                                                {level}
                                                            </span>
                                                        ) : (
                                                            '-'
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                        <tr className="bg-indigo-50/50 font-bold text-indigo-950">
                                            <td colSpan={2} className="p-2.5 text-right">คะแนนรวมทั้งหมด:</td>
                                            <td className="p-2.5 text-center font-mono text-sm text-indigo-700">
                                                {detailRecord.has_score && detailRecord.total_score !== null
                                                    ? detailRecord.total_score.toFixed(2)
                                                    : '-'}
                                            </td>
                                            <td className="p-2.5 text-center">
                                                {detailRecord.has_score ? (
                                                    <StatusBadge tone="success">มีผลคะแนน</StatusBadge>
                                                ) : (
                                                    <StatusBadge tone="neutral">ไม่มีคะแนน</StatusBadge>
                                                )}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        {detailRecord.notes && (
                            <div className="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                                <strong>หมายเหตุ:</strong> {detailRecord.notes}
                            </div>
                        )}

                        <div className="flex justify-end pt-2">
                            <Button appearance="outline" onClick={() => setDetailRecord(null)}>
                                ปิดหน้าต่าง
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            {/* Modal: Add / Edit Record */}
            {(isAddModalOpen || editingRecord) && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-xs">
                    <div className="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl space-y-4 animate-in fade-in zoom-in-95 duration-150 max-h-[90vh] overflow-y-auto">
                        <div className="flex items-start justify-between border-b border-slate-100 pb-3">
                            <h3 className="text-lg font-bold text-slate-900">
                                {editingRecord ? 'แก้ไขข้อมูลคะแนน N-NET' : 'เพิ่มข้อมูลผลสอบ N-NET'}
                            </h3>
                            <button
                                type="button"
                                onClick={() => {
                                    setIsAddModalOpen(false);
                                    setEditingRecord(null);
                                }}
                                className="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                            >
                                <X size={20} />
                            </button>
                        </div>

                        <div className="space-y-3 text-xs">
                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">
                                        เลขประจำตัวประชาชน (13 หลัก) *
                                    </label>
                                    <input
                                        type="text"
                                        maxLength={13}
                                        value={formDraft.citizen_id}
                                        disabled={!!editingRecord}
                                        onChange={(e) => setFormDraft({ ...formDraft, citizen_id: e.target.value })}
                                        placeholder="xxxxxxxxxxxxx"
                                        className="w-full rounded-xl border border-slate-300 p-2 text-sm font-mono bg-white disabled:bg-slate-100 focus:border-indigo-500 outline-none"
                                    />
                                </div>
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">
                                        เลขที่นั่งสอบ
                                    </label>
                                    <input
                                        type="text"
                                        value={formDraft.seat_no}
                                        onChange={(e) => setFormDraft({ ...formDraft, seat_no: e.target.value })}
                                        placeholder="เช่น 14001471"
                                        className="w-full rounded-xl border border-slate-300 p-2 text-sm font-mono bg-white focus:border-indigo-500 outline-none"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-2 gap-3">
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">ชื่อ - สกุล *</label>
                                    <input
                                        type="text"
                                        value={formDraft.student_name}
                                        onChange={(e) => setFormDraft({ ...formDraft, student_name: e.target.value })}
                                        placeholder="ชื่อ-สกุล นักศึกษา"
                                        className="w-full rounded-xl border border-slate-300 p-2 text-sm bg-white focus:border-indigo-500 outline-none"
                                    />
                                </div>
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">รหัสนักศึกษา (ถ้ามี)</label>
                                    <input
                                        type="text"
                                        value={formDraft.student_code}
                                        onChange={(e) => setFormDraft({ ...formDraft, student_code: e.target.value })}
                                        placeholder="เช่น 6650100001"
                                        className="w-full rounded-xl border border-slate-300 p-2 text-sm font-mono bg-white focus:border-indigo-500 outline-none"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-3">
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">ระดับชั้น</label>
                                    <select
                                        value={formDraft.education_level}
                                        disabled={!!editingRecord}
                                        onChange={(e) => setFormDraft({ ...formDraft, education_level: Number(e.target.value) })}
                                        className="w-full rounded-xl border border-slate-300 p-2 text-xs bg-white disabled:bg-slate-100 outline-none"
                                    >
                                        <option value={1}>ประถมศึกษา</option>
                                        <option value={2}>มัธยมศึกษาตอนต้น</option>
                                        <option value={3}>มัธยมศึกษาตอนปลาย</option>
                                    </select>
                                </div>
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">ปีการศึกษา</label>
                                    <input
                                        type="text"
                                        value={formDraft.academic_year}
                                        disabled={!!editingRecord}
                                        onChange={(e) => setFormDraft({ ...formDraft, academic_year: e.target.value })}
                                        className="w-full rounded-xl border border-slate-300 p-2 text-xs bg-white disabled:bg-slate-100 outline-none"
                                    />
                                </div>
                                <div>
                                    <label className="block font-bold text-slate-700 mb-1">ครั้งที่</label>
                                    <select
                                        value={formDraft.round}
                                        disabled={!!editingRecord}
                                        onChange={(e) => setFormDraft({ ...formDraft, round: Number(e.target.value) })}
                                        className="w-full rounded-xl border border-slate-300 p-2 text-xs bg-white disabled:bg-slate-100 outline-none"
                                    >
                                        <option value={1}>ครั้งที่ 1</option>
                                        <option value={2}>ครั้งที่ 2</option>
                                    </select>
                                </div>
                            </div>

                            <div className="pt-2 border-t border-slate-100">
                                <label className="inline-flex items-center gap-2 cursor-pointer mb-2">
                                    <input
                                        type="checkbox"
                                        checked={formDraft.has_score}
                                        onChange={(e) => setFormDraft({ ...formDraft, has_score: e.target.checked })}
                                        className="rounded text-indigo-600 focus:ring-indigo-500"
                                    />
                                    <span className="font-bold text-slate-800">มีผลคะแนนสอบ (เข้าสอบ)</span>
                                </label>

                                {formDraft.has_score && (
                                    <div className="space-y-2 mt-2 p-3 bg-slate-50 rounded-xl border border-slate-200">
                                        <div className="font-bold text-slate-700 mb-1">คะแนน 5 สาระการเรียนรู้:</div>
                                        <div className="grid grid-cols-5 gap-2">
                                            {STANDARD_SUBJECT_NAMES.map((name, i) => (
                                                <div key={i}>
                                                    <label className="block text-[11px] text-slate-600 truncate mb-1" title={name}>
                                                        {name}
                                                    </label>
                                                    <input
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        max="100"
                                                        value={formDraft.scores[i]}
                                                        onChange={(e) => {
                                                            const newScores = [...formDraft.scores];
                                                            newScores[i] = e.target.value;
                                                            // Auto calculate sum if total is empty or sum
                                                            const sum = newScores.reduce((acc, v) => acc + (v !== '' ? Number(v) : 0), 0);
                                                            setFormDraft({
                                                                ...formDraft,
                                                                scores: newScores,
                                                                total_score: sum > 0 ? String(sum) : formDraft.total_score,
                                                            });
                                                        }}
                                                        placeholder="0.00"
                                                        className="w-full rounded-lg border border-slate-300 p-1.5 text-center text-xs font-mono bg-white outline-none"
                                                    />
                                                </div>
                                            ))}
                                        </div>

                                        <div className="pt-2 flex items-center justify-between">
                                            <span className="font-bold text-slate-700">คะแนนรวมทั้งหมด:</span>
                                            <input
                                                type="number"
                                                step="0.01"
                                                min="0"
                                                value={formDraft.total_score}
                                                onChange={(e) => setFormDraft({ ...formDraft, total_score: e.target.value })}
                                                placeholder="คะแนนรวม"
                                                className="w-28 rounded-lg border border-slate-300 p-1.5 text-center text-xs font-bold text-indigo-700 font-mono bg-white outline-none"
                                            />
                                        </div>
                                    </div>
                                )}
                            </div>

                            <div>
                                <label className="block font-bold text-slate-700 mb-1">หมายเหตุ</label>
                                <textarea
                                    rows={2}
                                    value={formDraft.notes}
                                    onChange={(e) => setFormDraft({ ...formDraft, notes: e.target.value })}
                                    placeholder="หมายเหตุเพิ่มเติม (ถ้ามี)"
                                    className="w-full rounded-xl border border-slate-300 p-2 text-xs bg-white focus:border-indigo-500 outline-none"
                                />
                            </div>
                        </div>

                        <div className="flex justify-end gap-2 pt-3 border-t border-slate-100">
                            <Button
                                appearance="subtle"
                                onClick={() => {
                                    setIsAddModalOpen(false);
                                    setEditingRecord(null);
                                }}
                            >
                                ยกเลิก
                            </Button>
                            <Button appearance="primary" disabled={isSaving} onClick={handleSaveForm}>
                                {isSaving ? 'กำลังบันทึก...' : 'บันทึกข้อมูล'}
                            </Button>
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}
