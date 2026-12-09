import { Dialog, DialogActions, DialogContent, DialogTitle } from '@mui/material';
import { BookOpenText, DownloadSimple, Files, WarningCircle } from '@phosphor-icons/react';
import { useQuery } from '@tanstack/react-query';
import { useId, useMemo, useState, type FormEvent } from 'react';
import { PdfFileIcon } from '../../components/FileTypeIcon';
import { Button, Field, Select, Spinner } from '../../components/MaterialUI';
import { QueryError } from '../../components/QueryState';
import { SearchableSelect } from '../../components/SearchableSelect';
import { apiGet } from '../../lib/api';
import { useSelectedDistrictId } from '../../lib/districtSelection';
import {
    buildKsn4OptionsPath,
    buildKsn4SignedUrlPath,
    KSN4_EDUCATION_LEVELS,
    resolveEffectiveGroup,
    resolveEffectiveSubject,
    summarizeKsn4Selection,
    type Ksn4Layout,
    type Ksn4Mode,
    type Ksn4OptionsPayload,
    type Ksn4SignedUrlPayload,
} from './ksn4Model';

type Ksn4PrintProps = {
    initialTerm: string;
    initialTerms: string[];
    initialLevel: string;
    initialGroup: string;
    initialSubjectCode: string;
    disabled?: boolean;
};

const numberFormat = new Intl.NumberFormat('th-TH');

export function Ksn4PrintAction(props: Ksn4PrintProps) {
    const district = useSelectedDistrictId();

    return <Ksn4PrintButton key={district ?? ''} district={district} {...props} />;
}

function Ksn4PrintButton({
    district,
    disabled,
    ...initial
}: Ksn4PrintProps & { district: string | null }) {
    const [open, setOpen] = useState(false);

    return <>
        <Button
            type="button"
            size="small"
            appearance="outline"
            icon={<PdfFileIcon size={18} />}
            disabled={disabled}
            onClick={() => setOpen(true)}
        >
            พิมพ์ กศน.4
        </Button>
        {open && <Ksn4PrintDialog district={district} close={() => setOpen(false)} {...initial} />}
    </>;
}

function Ksn4PrintDialog({
    district,
    initialTerm,
    initialTerms,
    initialLevel,
    initialGroup,
    initialSubjectCode,
    close,
}: Omit<Ksn4PrintProps, 'disabled'> & { district: string | null; close: () => void }) {
    const dialogTitleId = useId();
    const formId = useId();
    const includeScoresId = useId();

    const [mode, setMode] = useState<Ksn4Mode>(() => (initialGroup && !initialSubjectCode ? 'group_all' : 'subject'));
    const [term, setTerm] = useState(initialTerm && initialTerm !== 'all' ? initialTerm : '');
    const [level, setLevel] = useState(initialLevel);
    const [group, setGroup] = useState(initialGroup);
    const [subjectCode, setSubjectCode] = useState(initialSubjectCode);
    const [layout, setLayout] = useState<Ksn4Layout>('full');
    const [includeScores, setIncludeScores] = useState(true);
    const [submitting, setSubmitting] = useState<'inline' | 'attachment' | null>(null);
    const [actionError, setActionError] = useState('');
    const [fallbackPdfUrl, setFallbackPdfUrl] = useState('');

    // First query resolves available levels & groups for the selected term/level.
    const scopeQuery = useQuery({
        queryKey: ['learning', 'scores', 'ksn4', 'scope', district, term, level],
        queryFn: ({ signal }) => apiGet<Ksn4OptionsPayload>(
            buildKsn4OptionsPath({ term, level }),
            signal,
            { 'X-District-Id': district ?? '' },
        ),
        meta: { loadingIndicator: 'silent' },
        refetchOnWindowFocus: false,
        placeholderData: (previous) => previous,
    });

    const scopePayload = scopeQuery.data?.data;
    const effectiveTerm = term || scopePayload?.selected_term || initialTerms[0] || '';
    const terms = useMemo(() => {
        return Array.from(new Set([
            ...(scopePayload?.terms ?? []),
            ...initialTerms,
            ...(effectiveTerm ? [effectiveTerm] : []),
        ].filter((value) => value && value !== 'all')));
    }, [scopePayload?.terms, initialTerms, effectiveTerm]);

    const levelOptions = useMemo(() => {
        if (scopePayload?.levels && scopePayload.levels.length > 0) {
            return scopePayload.levels.map((item) => ({ value: String(item.value), label: item.label }));
        }
        return KSN4_EDUCATION_LEVELS.map((item) => ({ ...item }));
    }, [scopePayload?.levels]);

    const effectiveLevel = useMemo(() => {
        if (level && levelOptions.some((item) => item.value === level)) {
            return level;
        }
        if (scopePayload?.selected_level) {
            return String(scopePayload.selected_level);
        }
        return levelOptions[0]?.value ?? '';
    }, [level, levelOptions, scopePayload?.selected_level]);

    const groups = scopePayload?.groups ?? [];
    const effectiveGroup = useMemo(
        () => resolveEffectiveGroup(group, groups, mode),
        [group, groups, mode],
    );

    // Second query loads exact registered subjects & counts for the effective group when filtered.
    const needsGroupSubjectQuery = effectiveGroup !== '' && effectiveLevel !== '';
    const groupOptionsQuery = useQuery({
        queryKey: ['learning', 'scores', 'ksn4', 'group-subjects', district, effectiveTerm, effectiveLevel, effectiveGroup],
        queryFn: ({ signal }) => apiGet<Ksn4OptionsPayload>(
            buildKsn4OptionsPath({ term: effectiveTerm, level: effectiveLevel, group: effectiveGroup }),
            signal,
            { 'X-District-Id': district ?? '' },
        ),
        enabled: needsGroupSubjectQuery,
        meta: { loadingIndicator: 'silent' },
        refetchOnWindowFocus: false,
        placeholderData: (previous) => previous,
    });

    const isLoadingOptions = scopeQuery.isFetching || (needsGroupSubjectQuery && groupOptionsQuery.isFetching);
    const hasOptionsError = scopeQuery.isError || (needsGroupSubjectQuery && groupOptionsQuery.isError);
    const activePayload = needsGroupSubjectQuery ? groupOptionsQuery.data?.data : scopePayload;
    const subjects = activePayload?.subjects ?? [];
    const effectiveSubjectCode = useMemo(
        () => resolveEffectiveSubject(subjectCode, subjects),
        [subjectCode, subjects],
    );

    const groupChoices = useMemo(
        () => groups.map((item) => ({
            value: item.code,
            label: `${item.label} (${numberFormat.format(item.student_count)} คน)`,
        })),
        [groups],
    );

    const subjectChoices = useMemo(
        () => subjects.map((item) => ({
            value: item.code,
            label: `${item.code} ${item.name} (${numberFormat.format(item.student_count)} คน)`,
        })),
        [subjects],
    );

    const currentSelection = useMemo(() => ({
        mode,
        term: effectiveTerm,
        level: effectiveLevel,
        group: effectiveGroup,
        subjectCode: mode === 'subject' ? effectiveSubjectCode : '',
        layout,
        includeScores,
    }), [mode, effectiveTerm, effectiveLevel, effectiveGroup, effectiveSubjectCode, layout, includeScores]);

    const summary = useMemo(
        () => summarizeKsn4Selection(currentSelection, subjects),
        [currentSelection, subjects],
    );

    const selectedGroupMeta = groups.find((item) => item.code === effectiveGroup || item.name === effectiveGroup);
    const selectedLevelLabel = levelOptions.find((item) => item.value === effectiveLevel)?.label ?? '';

    const generatePdf = async (disposition: 'inline' | 'attachment') => {
        if (!summary.valid || submitting !== null) {
            setActionError(summary.reason ?? 'กรุณาตรวจสอบตัวเลือกก่อนสร้าง PDF');
            return;
        }
        setSubmitting(disposition);
        setActionError('');
        setFallbackPdfUrl('');
        try {
            const response = await apiGet<Ksn4SignedUrlPayload>(
                buildKsn4SignedUrlPath(currentSelection, disposition),
                undefined,
                { 'X-District-Id': district ?? '' },
            );
            const targetUrl = disposition === 'attachment' ? response.data.pdf_url : response.data.url;
            if (!targetUrl) {
                throw new Error('ไม่สามารถเตรียมลิงก์ไฟล์ PDF กศน.4 ได้');
            }
            if (disposition === 'attachment') {
                const link = document.createElement('a');
                link.href = targetUrl;
                link.rel = 'noopener noreferrer';
                document.body.appendChild(link);
                link.click();
                link.remove();
            } else {
                const opened = window.open(targetUrl, '_blank', 'noopener,noreferrer');
                if (!opened) {
                    setFallbackPdfUrl(targetUrl);
                }
            }
        } catch (error) {
            setActionError(error instanceof Error ? error.message : 'ไม่สามารถสร้างไฟล์ PDF กศน.4 ได้');
        } finally {
            setSubmitting(null);
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        void generatePdf('inline');
    };

    return (
        <Dialog
            open
            onClose={() => { if (!submitting) close(); }}
            fullWidth
            maxWidth="md"
            aria-labelledby={dialogTitleId}
            slotProps={{
                paper: {
                    className: 'ksn4-dialog',
                    sx: {
                        m: { xs: 1.5, sm: 3.5 },
                        width: { xs: 'calc(100% - 24px)', sm: 'calc(100% - 56px)' },
                    },
                },
            }}
        >
            <DialogTitle id={dialogTitleId}>
                <div className="flex items-center gap-2.5">
                    <PdfFileIcon size={22} />
                    <span>พิมพ์เอกสาร กศน.4 (PDF)</span>
                </div>
            </DialogTitle>
            <DialogContent dividers>
                <p className="ksn4-subtitle text-sm leading-6">
                    เลือกระดับชั้นและกลุ่มเรียน เพื่อพิมพ์เอกสารบันทึกผลการพัฒนาคุณภาพผู้เรียน (กศน. 4-ถ) แยกเป็นรายวิชา หรือพิมพ์รวมทุกรายวิชาที่ลงทะเบียนของกลุ่มเรียนในไฟล์ PDF เดียว
                </p>

                {hasOptionsError && (
                    <div className="mt-4">
                        <QueryError onRetry={() => {
                            void scopeQuery.refetch();
                            if (needsGroupSubjectQuery) void groupOptionsQuery.refetch();
                        }} />
                    </div>
                )}

                <form id={formId} onSubmit={handleSubmit} className="mt-4 space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="ภาคเรียน">
                            <Select
                                value={effectiveTerm}
                                onChange={(_, option) => {
                                    setTerm(option.value);
                                    setGroup('');
                                    setSubjectCode('');
                                    setActionError('');
                                }}
                                inputProps={{ 'aria-label': 'ภาคเรียน' }}
                            >
                                {terms.length === 0 && <option value="">ภาคเรียนล่าสุด</option>}
                                {terms.map((value) => <option key={value} value={value}>{value}</option>)}
                            </Select>
                        </Field>
                        <Field label="ระดับการศึกษา">
                            <Select
                                value={effectiveLevel}
                                onChange={(_, option) => {
                                    setLevel(option.value);
                                    setGroup('');
                                    setSubjectCode('');
                                    setActionError('');
                                }}
                                inputProps={{ 'aria-label': 'ระดับการศึกษา' }}
                            >
                                {levelOptions.map((item) => (
                                    <option key={item.value} value={item.value}>{item.label}</option>
                                ))}
                            </Select>
                        </Field>
                    </div>

                    <fieldset className="ksn4-fieldset">
                        <legend className="ksn4-legend">รูปแบบการพิมพ์ กศน.4</legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            <label className={`ksn4-mode-card ${mode === 'subject' ? 'is-selected' : ''}`}>
                                <input
                                    type="radio"
                                    name="ksn4_mode"
                                    value="subject"
                                    checked={mode === 'subject'}
                                    onChange={() => {
                                        setMode('subject');
                                        setActionError('');
                                    }}
                                    className="ksn4-radio"
                                />
                                <span className="min-w-0">
                                    <span className="flex items-center gap-1.5 text-sm font-bold">
                                        <BookOpenText size={16} weight="bold" aria-hidden="true" />
                                        พิมพ์แยกเป็นรายวิชา
                                    </span>
                                    <span className="ksn4-mode-desc mt-0.5 block text-xs leading-5">
                                        เลือก 1 รายวิชา สำหรับกลุ่มเรียนที่ระบุ หรือทุกกลุ่มในระดับนี้
                                    </span>
                                </span>
                            </label>
                            <label className={`ksn4-mode-card ${mode === 'group_all' ? 'is-selected' : ''}`}>
                                <input
                                    type="radio"
                                    name="ksn4_mode"
                                    value="group_all"
                                    checked={mode === 'group_all'}
                                    onChange={() => {
                                        setMode('group_all');
                                        setActionError('');
                                    }}
                                    className="ksn4-radio"
                                />
                                <span className="min-w-0">
                                    <span className="flex items-center gap-1.5 text-sm font-bold">
                                        <Files size={16} weight="bold" aria-hidden="true" />
                                        รายวิชาที่ลงทะเบียนทั้งหมดของกลุ่ม
                                    </span>
                                    <span className="ksn4-mode-desc mt-0.5 block text-xs leading-5">
                                        รวม กศน.4 ทุกรายวิชาที่นักศึกษาในกลุ่มเรียนนั้นลงทะเบียนไว้ในไฟล์เดียว
                                    </span>
                                </span>
                            </label>
                        </div>
                    </fieldset>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={mode === 'group_all' ? 'กลุ่มเรียน (จำเป็น)' : 'กลุ่มเรียน'}>
                            {mode === 'group_all' || groups.length <= 1 ? (
                                <Select
                                    value={effectiveGroup}
                                    onChange={(_, option) => {
                                        setGroup(option.value);
                                        setActionError('');
                                    }}
                                    inputProps={{ 'aria-label': 'กลุ่มเรียน' }}
                                >
                                    {groups.length === 0 && <option value="">ไม่พบกลุ่มเรียนในระดับนี้</option>}
                                    {groups.map((item) => (
                                        <option key={item.code} value={item.code}>
                                            {item.label} ({numberFormat.format(item.student_count)} คน)
                                        </option>
                                    ))}
                                </Select>
                            ) : (
                                <SearchableSelect
                                    value={effectiveGroup}
                                    options={groupChoices}
                                    allLabel="ทุกกลุ่มเรียนในระดับนี้"
                                    onChange={(value) => {
                                        setGroup(value);
                                        setActionError('');
                                    }}
                                    aria-label="กลุ่มเรียน"
                                />
                            )}
                        </Field>

                        {mode === 'subject' ? (
                            <Field label="รายวิชา">
                                <SearchableSelect
                                    value={effectiveSubjectCode}
                                    options={subjectChoices}
                                    allLabel={subjects.length === 0 ? 'ไม่พบรายวิชาที่ลงทะเบียน' : 'เลือกรายวิชา'}
                                    onChange={(value) => {
                                        setSubjectCode(value);
                                        setActionError('');
                                    }}
                                    aria-label="รายวิชา"
                                />
                            </Field>
                        ) : (
                            <Field label="ส่วนประกอบเอกสาร">
                                <Select
                                    value={layout}
                                    onChange={(_, option) => setLayout(option.value as Ksn4Layout)}
                                    inputProps={{ 'aria-label': 'ส่วนประกอบเอกสาร' }}
                                >
                                    <option value="full">ครบชุด กศน.4 (ปก + ตารางคะแนน + เกณฑ์การวัดผล + เกณฑ์คุณธรรม)</option>
                                    <option value="compact">เฉพาะปกหน้าและตารางคะแนน (ประหยัดกระดาษ)</option>
                                </Select>
                            </Field>
                        )}
                    </div>

                    {mode === 'subject' && (
                        <Field label="ส่วนประกอบเอกสาร">
                            <Select
                                value={layout}
                                onChange={(_, option) => setLayout(option.value as Ksn4Layout)}
                                inputProps={{ 'aria-label': 'ส่วนประกอบเอกสาร' }}
                            >
                                <option value="full">ครบชุด กศน.4 (ปก + ตารางคะแนน + เกณฑ์การวัดผล + เกณฑ์คุณธรรม)</option>
                                <option value="compact">เฉพาะปกหน้าและตารางคะแนน (ประหยัดกระดาษ)</option>
                            </Select>
                        </Field>
                    )}

                    <div className="ksn4-checkbox-row">
                        <input
                            id={includeScoresId}
                            type="checkbox"
                            checked={includeScores}
                            onChange={(event) => setIncludeScores(event.target.checked)}
                            className="ksn4-checkbox"
                        />
                        <label htmlFor={includeScoresId} className="cursor-pointer text-sm leading-6">
                            แสดงคะแนนและผลการเรียนที่บันทึกไว้ในระบบ <span className="ksn4-muted text-xs">(หากไม่ติ๊ก จะเว้นช่องคะแนนว่างเพื่อกรอกด้วยมือ)</span>
                        </label>
                    </div>

                    <div className="ksn4-summary-box" role="status" aria-live="polite">
                        {isLoadingOptions && !activePayload ? (
                            <div className="flex items-center gap-2 text-sm">
                                <Spinner size="tiny" />
                                <span>กำลังโหลดรายชื่อกลุ่มเรียนและรายวิชา…</span>
                            </div>
                        ) : summary.valid ? (
                            <>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm font-bold">
                                        พร้อมพิมพ์ {numberFormat.format(summary.bookletCount)} ชุด ({numberFormat.format(summary.studentCount)} รายการนักศึกษา · ประมาณ {numberFormat.format(summary.estimatedPages)} หน้า)
                                    </p>
                                    <span className="ksn4-summary-meta text-xs font-semibold">
                                        {selectedLevelLabel}{effectiveTerm ? ` · ภาคเรียน ${effectiveTerm}` : ''}{selectedGroupMeta ? ` · ${selectedGroupMeta.label}` : ''}
                                    </span>
                                </div>
                                {mode === 'group_all' && summary.subjects.length > 0 && (
                                    <ul className="ksn4-subject-list mt-2.5">
                                        {summary.subjects.map((subject) => (
                                            <li key={subject.code} className="ksn4-subject-chip">
                                                <span className="font-mono font-bold">{subject.code}</span>
                                                <span className="truncate">{subject.name}</span>
                                                <span className="ksn4-subject-count">{numberFormat.format(subject.student_count)} คน</span>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </>
                        ) : (
                            <p className="flex items-center gap-2 text-sm text-amber-800">
                                <WarningCircle size={18} weight="bold" aria-hidden="true" />
                                <span>{summary.reason}</span>
                            </p>
                        )}
                    </div>

                    {actionError && (
                        <p role="alert" className="rounded-xl bg-rose-50 px-3.5 py-2.5 text-sm font-medium text-rose-800">
                            {actionError}
                        </p>
                    )}

                    {fallbackPdfUrl && (
                        <p role="status" className="rounded-xl bg-amber-50 px-3.5 py-2.5 text-sm text-amber-950">
                            เบราว์เซอร์บล็อกการเปิดแท็บใหม่อัตโนมัติ กรุณากด{' '}
                            <a href={fallbackPdfUrl} target="_blank" rel="noopener noreferrer" className="font-bold underline">
                                เปิดไฟล์ PDF กศน.4 ที่นี่
                            </a>
                        </p>
                    )}
                </form>
            </DialogContent>
            <DialogActions sx={{ px: 3, py: 2, gap: 1, flexWrap: 'wrap' }}>
                <Button type="button" appearance="outline" onClick={close} disabled={submitting !== null}>
                    ปิด
                </Button>
                <Button
                    type="button"
                    appearance="outline"
                    icon={<DownloadSimple size={18} weight="bold" aria-hidden="true" />}
                    disabled={!summary.valid || submitting !== null || isLoadingOptions}
                    onClick={() => void generatePdf('attachment')}
                >
                    {submitting === 'attachment' ? 'กำลังสร้างไฟล์…' : 'ดาวน์โหลด PDF'}
                </Button>
                <Button
                    type="submit"
                    form={formId}
                    appearance="primary"
                    icon={<PdfFileIcon size={18} />}
                    disabled={!summary.valid || submitting !== null || isLoadingOptions}
                >
                    {submitting === 'inline' ? 'กำลังสร้าง PDF…' : 'เปิดดู / พิมพ์ PDF'}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
