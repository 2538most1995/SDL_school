import { Dialog, DialogActions, DialogContent, DialogTitle } from '@mui/material';
import { ChartBar } from '@phosphor-icons/react';
import { useQuery } from '@tanstack/react-query';
import { useId, useState } from 'react';
import { Button, Field, Select, Spinner } from '../../components/MaterialUI';
import { QueryError } from '../../components/QueryState';
import { apiGet } from '../../lib/api';
import { useSelectedDistrictId } from '../../lib/districtSelection';

const title = 'คะแนนปลายภาคเฉลี่ยรายวิชา';
const subjectTypes = {
    compulsory: 'วิชาบังคับ',
    elective: 'วิชาเลือก',
} as const;
type SubjectType = keyof typeof subjectTypes;

type FinalExamAverageRow = {
    term: string;
    level: number;
    level_label: string;
    subject_code: string;
    subject_name: string;
    subject_type: SubjectType | null;
    exam_count: number;
    average_final_score: number;
};

type FinalExamAverageReport = {
    selected_term: string | null;
    terms: string[];
    rows: FinalExamAverageRow[];
};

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
    district, initialTerm, initialTerms, level, group, levelName, groupName, close,
}: ReportFilters & { district: string | null; close: () => void }) {
    const dialogTitle = useId();
    const [term, setTerm] = useState(initialTerm);
    const [subjectType, setSubjectType] = useState<SubjectType | ''>('');

    const report = useQuery({
        queryKey: ['learning', 'scores', 'imported', 'final-averages', district, term, subjectType, level, group],
        queryFn: ({ signal }) => {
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
        },
        meta: { loadingIndicator: 'silent' },
        refetchOnWindowFocus: false,
        placeholderData: (previous) => previous,
    });

    const payload = report.data?.data;
    const terms = Array.from(new Set([
        ...(payload?.terms ?? initialTerms),
        ...(term && term !== 'all' ? [term] : []),
    ]));
    const selectedTerm = term || payload?.selected_term || '';
    const scope = [levelName, groupName].filter(Boolean).join(' · ');
    const waiting = report.isPending || report.isPlaceholderData;

    return (
        <Dialog open onClose={close} fullWidth maxWidth="md" aria-labelledby={dialogTitle}
            slotProps={{ paper: { sx: { m: { xs: 2, sm: 4 }, width: { xs: 'calc(100% - 32px)', sm: 'calc(100% - 64px)' } } } }}>
            <DialogTitle id={dialogTitle}>{title}</DialogTitle>
            <DialogContent dividers>
                <p className="text-sm leading-6 text-slate-600">
                    เฉลี่ยจากคะแนนปลายภาคของผู้ลงทะเบียนเรียนปกติที่มีคะแนนสอบ
                </p>
                {scope && <p className="mt-1 text-sm font-medium text-slate-700">{scope}</p>}
                <div className="mb-4 mt-4 grid gap-3 sm:grid-cols-2">
                    <Field label="ภาคเรียน">
                        <Select value={selectedTerm} onChange={(_, option) => setTerm(option.value)} inputProps={{ 'aria-label': 'ภาคเรียน' }}>
                            {!selectedTerm && <option value="">ภาคเรียนล่าสุด</option>}
                            {terms.map((value) => <option key={value} value={value}>{value}</option>)}
                            <option value="all">ทุกภาคเรียน</option>
                        </Select>
                    </Field>
                    <Field label="ประเภทวิชา">
                        <Select value={subjectType} onChange={(_, option) => setSubjectType(option.value as SubjectType | '')} inputProps={{ 'aria-label': 'ประเภทวิชา' }}>
                            <option value="">ทุกประเภท</option>
                            {Object.entries(subjectTypes).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                        </Select>
                    </Field>
                </div>
                {waiting && <Spinner size="tiny" label="กำลังโหลดคะแนนเฉลี่ย" className="motion-reduce:[&_.MuiCircularProgress-root]:hidden" />}
                {report.isError && <QueryError message="ไม่สามารถโหลดคะแนนเฉลี่ยรายวิชาได้" onRetry={() => report.refetch()} />}
                {!waiting && !report.isError && payload && (
                    payload.rows.length
                        ? <FinalExamAveragesTable rows={payload.rows} showTerm={selectedTerm === 'all'} />
                        : <p className="rounded-lg border border-slate-200 px-4 py-5 text-center text-sm text-slate-600" role="status">ไม่พบคะแนนสอบปลายภาคตามตัวกรองที่เลือก</p>
                )}
            </DialogContent>
            <DialogActions>
                <Button onClick={close}>ปิด</Button>
            </DialogActions>
        </Dialog>
    );
}

function FinalExamAveragesTable({ rows, showTerm }: { rows: FinalExamAverageRow[]; showTerm: boolean }) {
    return (
        <div className="overflow-hidden rounded-xl border border-slate-200">
            <table className="w-full table-fixed text-sm md:table-auto">
                <caption className="sr-only">{title}</caption>
                <thead className="border-b border-slate-200 bg-slate-50 text-slate-800">
                    <tr>
                        {showTerm && <th scope="col" className="hidden px-3 py-2.5 text-left md:table-cell">ภาคเรียน</th>}
                        <th scope="col" className="px-3 py-2.5 text-left">รายวิชา</th>
                        <th scope="col" className="hidden px-3 py-2.5 text-left md:table-cell">ระดับ</th>
                        <th scope="col" className="hidden px-3 py-2.5 text-left md:table-cell">ประเภทวิชา</th>
                        <th scope="col" className="w-19 px-2 py-2.5 text-right md:w-auto md:px-3">ผู้มีคะแนนสอบ</th>
                        <th scope="col" className="w-16 px-2 py-2.5 text-right md:w-auto md:px-3">เฉลี่ย</th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-slate-200">
                    {rows.map((row) => {
                        const typeLabel = (row.subject_type && subjectTypes[row.subject_type]) || 'ไม่ระบุประเภท';
                        return (
                            <tr key={`${row.term}|${row.level}|${row.subject_code}`} className="even:bg-slate-50">
                                {showTerm && <td className="hidden whitespace-nowrap px-3 py-2.5 md:table-cell">{row.term}</td>}
                                <th scope="row" className="break-words px-3 py-2.5 text-left font-semibold text-slate-900">
                                    <span className="block text-xs text-slate-600">{row.subject_code}</span>
                                    {row.subject_name !== row.subject_code && <span className="block">{row.subject_name}</span>}
                                    <span className="mt-1 block text-xs font-normal leading-relaxed text-slate-600 md:hidden">
                                        {showTerm && `${row.term} · `}{row.level_label} · {typeLabel}
                                    </span>
                                </th>
                                <td className="hidden px-3 py-2.5 md:table-cell">{row.level_label}</td>
                                <td className="hidden px-3 py-2.5 md:table-cell">{typeLabel}</td>
                                <td className="px-2 py-2.5 text-right tabular-nums md:px-3">{countFormatter.format(row.exam_count)}</td>
                                <td className="px-2 py-2.5 text-right font-bold tabular-nums text-brand-800 md:px-3">{scoreFormatter.format(row.average_final_score)}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
