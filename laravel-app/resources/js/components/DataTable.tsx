import { CaretDown, CaretUp, CaretUpDown } from '@phosphor-icons/react';
import {
    Box,
    Button,
    Card,
    Paper,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Typography,
} from '@mui/material';
import {
    flexRender,
    getCoreRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    useReactTable,
    type Column,
    type ColumnDef,
    type Header,
    type PaginationState,
    type RowData,
    type SortingState,
} from '@tanstack/react-table';
import { useEffect, useRef, useState } from 'react';
import { downloadExcel } from '../lib/excel';
import { buildTableExportSheet, type TableExportField } from '../lib/tableExport';
import { ExcelFileIcon } from './FileTypeIcon';
import { Pagination } from './Pagination';
import { EmptyState } from './QueryState';

declare module '@tanstack/react-table' {
    interface ColumnMeta<TData extends RowData, TValue> {
        exportFields?: TableExportField<TData>[];
        compactSize?: number;
        compactHeader?: string;
        compactTextAlign?: 'left' | 'center' | 'right';
    }
}

type DataTableProps<T> = {
    data: T[];
    columns: ColumnDef<T, unknown>[];
    emptyTitle?: string;
    emptyDescription?: string;
    pageSize?: number;
    showPagination?: boolean;
    minWidth?: 'default' | 'wide' | 'extra-wide';
    responsiveMode?: 'cards' | 'compact-table';
    exportFileName?: string;
    exportSheetName?: string;
    disableExport?: boolean;
    exportDisabled?: boolean;
    onExport?: () => void;
    exportTitle?: string;
};

const minimumWidths = {
    default: 760,
    wide: 1040,
    'extra-wide': 1280,
} as const;

function getColumnSearchKey<T>(column: Column<T, unknown>): string {
    const header = typeof column.columnDef.header === 'string' ? column.columnDef.header : '';
    return `${column.id} ${header}`.toLocaleLowerCase('th-TH');
}

function isActionColumn<T>(column: Column<T, unknown>): boolean {
    return /actions|details|manage|open|select|จัดการ|รายละเอียด|เปิดสื่อ|เลือก/.test(getColumnSearchKey(column));
}

function getCompactColumnSize<T>(column: Column<T, unknown>): number {
    if (column.columnDef.meta?.compactSize) return column.columnDef.meta.compactSize;

    const key = getColumnSearchKey(column);

    if (isActionColumn(column)) return 46;
    if (/gpax|gpa|เพศ|คะแนน|จำนวน|ตาราง|คำเตือน|หน่วยกิต|ชั่วโมง|ภาคเรียน|วันเกิด|สิทธิ์/.test(key)) return 64;
    if (/สถานะ|ผลประเมิน|ผลการเรียน|การเข้าสอบ|จัดตาม|ประเภท/.test(key)) return 78;
    if (/รหัส|เลขบัตร|batch|ช่วง/.test(key)) return 88;
    if (/นักศึกษา|ชื่อผู้ใช้งาน|รายวิชา|รายการ|กิจกรรม|กลุ่ม|พื้นที่|ห้องสอบ/.test(key)) return 136;

    return Math.max(58, Math.min(column.getSize(), 128));
}

function getColumnAlignment<T>(column: Column<T, unknown>, compactTable: boolean): 'left' | 'center' | 'right' {
    if (column.columnDef.meta?.compactTextAlign) return column.columnDef.meta.compactTextAlign;
    if (isActionColumn(column)) return 'center';
    return 'left';
}

function TableHeaderLabel<T>({ header, compactTable }: { header: Header<T, unknown>; compactTable: boolean }) {
    const alignment = getColumnAlignment(header.column, compactTable);
    const isCenter = alignment === 'center';
    const isRight = alignment === 'right';
    const justify = isCenter ? 'center' : isRight ? 'flex-end' : 'flex-start';
    const textAlign = isCenter ? 'center' : isRight ? 'end' : 'start';

    const content = (
        <>
            <Box
                component="span"
                sx={{
                    display: compactTable && isActionColumn(header.column) ? 'none' : 'block',
                    minWidth: compactTable ? 0 : 'max-content',
                    overflow: compactTable ? 'hidden' : 'visible',
                    overflowWrap: 'normal',
                    textOverflow: 'clip',
                    whiteSpace: compactTable ? 'normal' : 'nowrap',
                    textAlign,
                    ...(compactTable ? {
                        '@media (min-width:1024px)': {
                            display: 'block',
                            minWidth: 'max-content',
                            overflow: 'visible',
                            whiteSpace: 'nowrap',
                            textAlign,
                        },
                    } : {}),
                }}
            >
                {compactTable && header.column.columnDef.meta?.compactHeader ? (
                    <>
                        <Box component="span" sx={{ display: 'block', '@media (min-width:1024px)': { display: 'none' } }}>
                            {header.column.columnDef.meta.compactHeader}
                        </Box>
                        <Box component="span" sx={{ display: 'none', '@media (min-width:1024px)': { display: 'block' } }}>
                            {flexRender(header.column.columnDef.header, header.getContext())}
                        </Box>
                    </>
                ) : flexRender(header.column.columnDef.header, header.getContext())}
            </Box>
            {header.column.getCanSort() && (
                <Box component="span" sx={{ display: compactTable ? 'none' : 'inline-flex', ml: 0.5, flexShrink: 0, '@media (min-width:1024px)': { display: 'inline-flex' } }}>
                    {header.column.getIsSorted() === 'asc'
                        ? <CaretUp size={13} />
                        : header.column.getIsSorted() === 'desc'
                            ? <CaretDown size={13} />
                            : <CaretUpDown size={13} />}
                </Box>
            )}
        </>
    );
    const sx = {
        display: 'inline-flex',
        alignItems: 'center',
        width: '100%',
        minWidth: 0,
        justifyContent: justify,
        px: 0,
        overflow: compactTable ? 'hidden' : 'visible',
        color: 'inherit',
        fontWeight: 600,
        '&.MuiButton-text.MuiButton-colorPrimary': { color: 'var(--ui-text)' },
        fontSize: compactTable ? '0.58rem' : '0.8125rem',
        lineHeight: compactTable ? 1.3 : 1.5,
        whiteSpace: compactTable ? 'normal' : 'nowrap',
        letterSpacing: 0,
        ...(compactTable ? {
            '@media (min-width:640px)': { fontSize: '0.66rem' },
            '@media (min-width:1024px)': {
                width: '100%',
                minWidth: 0,
                justifyContent: justify,
                overflow: 'visible',
                fontSize: '0.8125rem',
                lineHeight: 1.5,
                whiteSpace: 'nowrap',
            },
        } : {}),
    };

    return header.column.getCanSort()
        ? <Button variant="text" size="small" onClick={header.column.getToggleSortingHandler()} sx={sx}>{content}</Button>
        : <Box sx={sx}>{content}</Box>;
}

export function DataTable<T>({
    data,
    columns,
    emptyTitle = 'ยังไม่มีข้อมูล',
    emptyDescription = 'ข้อมูลจะแสดงที่นี่เมื่อมีรายการในระบบ',
    pageSize = 25,
    showPagination = true,
    minWidth = 'default',
    responsiveMode = 'compact-table',
    exportFileName,
    exportSheetName,
    disableExport = false,
    exportDisabled = false,
    onExport,
    exportTitle = 'ส่งออกเฉพาะข้อมูลที่แสดงตามตัวกรอง',
}: DataTableProps<T>) {
    const exportContainer = useRef<HTMLDivElement>(null);
    const [sorting, setSorting] = useState<SortingState>([]);
    const [pagination, setPagination] = useState<PaginationState>({ pageIndex: 0, pageSize });

    useEffect(() => {
        setPagination((current) => current.pageSize === pageSize ? current : { pageIndex: 0, pageSize });
    }, [pageSize]);

    const table = useReactTable({
        data,
        columns,
        state: { sorting, pagination },
        onSortingChange: setSorting,
        onPaginationChange: setPagination,
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: getSortedRowModel(),
        getPaginationRowModel: getPaginationRowModel(),
    });
    const compactTable = responsiveMode === 'compact-table';
    const exportColumns = table.getVisibleLeafColumns().filter((column) => !isActionColumn(column));
    const exportToExcel = () => {
        const pathLabel = window.location.pathname.split('/').filter(Boolean).at(-1) ?? 'ข้อมูล';
        const tableElement = exportContainer.current?.querySelector('table');
        if (!tableElement) throw new Error('ไม่พบตารางสำหรับส่งออก');
        const includedIndexes = table.getVisibleLeafColumns()
            .map((column, index) => ({ column, index }))
            .filter(({ column }) => !isActionColumn(column))
            .map(({ index }) => index);
        const headers = Array.from(tableElement.querySelectorAll('thead tr:last-child th'));
        const renderedRows = Array.from(tableElement.querySelectorAll('tbody tr'));
        const displayedText = (element: Element | undefined): string => (element?.textContent ?? '').replace(/\s+/g, ' ').trim();
        const displayedRows = table.getRowModel().rows;
        downloadExcel(exportFileName ?? pathLabel, [buildTableExportSheet(
            exportSheetName ?? 'ข้อมูล',
            includedIndexes.map((index) => ({
                header: displayedText(headers[index]),
                fields: table.getVisibleLeafColumns()[index].columnDef.meta?.exportFields,
            })),
            displayedRows.map((row, rowIndex) => {
                const cells = Array.from(renderedRows[rowIndex]?.querySelectorAll('td') ?? []);
                return { original: row.original, displayed: includedIndexes.map((index) => displayedText(cells[index])) };
            }),
        )]);
    };
    const compactTotalColumnSize = Math.max(
        table.getVisibleLeafColumns().reduce((sum, column) => sum + getCompactColumnSize(column), 0),
        1,
    );

    if (data.length === 0) {
        return <EmptyState title={emptyTitle} description={emptyDescription} />;
    }

    return (
        <Box
            ref={exportContainer}
            className={compactTable ? 'responsive-data-table responsive-data-table--compact' : 'responsive-data-table'}
            sx={{ minWidth: 0 }}
        >
            <Box
                sx={{
                    display: 'flex',
                    flexWrap: 'wrap',
                    alignItems: 'center',
                    justifyContent: 'space-between',
                    gap: 2,
                    mb: 1.5,
                    px: 0.5,
                    color: 'text.secondary',
                }}
            >
                <Typography variant="caption" sx={{ fontWeight: 700 }}>
                    {showPagination ? 'ทั้งหมด' : 'หน้านี้'} {data.length.toLocaleString('th-TH')} รายการ
                </Typography>
                <Box sx={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', gap: 1.5 }}>
                    <Typography variant="caption" sx={{ display: compactTable ? 'none' : 'block', '@media (min-width:1024px)': { display: 'block' } }}>
                        เลือกชื่อคอลัมน์เพื่อเรียงข้อมูล
                    </Typography>
                    {!disableExport && exportColumns.length > 0 && (
                        <Button variant="outlined" size="small" startIcon={<ExcelFileIcon size={18} />} aria-label={onExport ? 'ส่งออก Excel (ครบตามตัวกรอง แยกกลุ่มเรียน)' : 'ส่งออก Excel (ข้อมูลที่แสดง)'} title={exportTitle} onClick={onExport ?? exportToExcel} disabled={exportDisabled}>
                            ส่งออก Excel
                        </Button>
                    )}
                </Box>
            </Box>

            <TableContainer
                component={Paper}
                variant="outlined"
                sx={{
                    display: compactTable ? 'block' : 'none',
                    overflowX: 'auto',
                    scrollbarWidth: 'thin',
                    borderColor: 'divider',
                    borderRadius: compactTable ? '12px' : '16px',
                    bgcolor: 'background.paper',
                    boxShadow: 'none',
                    '@media (min-width:768px)': { display: 'block' },
                    ...(compactTable ? {
                        '@media (min-width:1024px)': {
                            overflowX: 'auto',
                            borderRadius: '16px',
                        },
                    } : {}),
                }}
            >
                <Table
                    aria-label={`ตารางข้อมูลทั้งหมด ${data.length.toLocaleString('th-TH')} รายการ`}
                    size="small"
                    stickyHeader
                    sx={{
                        minWidth: compactTable ? 0 : minimumWidths[minWidth],
                        width: '100%',
                        tableLayout: compactTable ? 'fixed' : 'auto',
                        color: 'text.primary',
                        ...(compactTable ? {
                            '@media (min-width:1024px)': {
                                minWidth: minimumWidths[minWidth],
                                tableLayout: 'auto',
                            },
                        } : {}),
                    }}
                >
                    <TableHead>
                        {table.getHeaderGroups().map((headerGroup) => (
                            <TableRow key={headerGroup.id}>
                                {headerGroup.headers.map((header) => (
                                    <TableCell
                                        key={header.id}
                                        align={getColumnAlignment(header.column, compactTable)}
                                        sx={{
                                            width: compactTable ? `${(getCompactColumnSize(header.column) / compactTotalColumnSize) * 100}%` : header.getSize(),
                                            minWidth: compactTable ? 0 : header.getSize(),
                                            maxWidth: compactTable ? `${(getCompactColumnSize(header.column) / compactTotalColumnSize) * 100}%` : 'none',
                                            height: 44,
                                            overflow: compactTable ? 'hidden' : 'visible',
                                            px: compactTable ? 0.3 : 1.5,
                                            py: 0,
                                            whiteSpace: compactTable ? 'normal' : 'nowrap',
                                            overflowWrap: compactTable ? 'normal' : 'normal',
                                            verticalAlign: 'middle',
                                            textAlign: getColumnAlignment(header.column, compactTable),
                                            bgcolor: 'color-mix(in srgb, var(--ui-navigation) 7%, var(--ui-surface))',
                                            ...(compactTable ? {
                                                '@media (min-width:640px)': { px: 0.6, py: 0 },
                                                '@media (min-width:1024px)': {
                                                    width: header.getSize(),
                                                    minWidth: header.getSize(),
                                                    maxWidth: 'none',
                                                    height: 44,
                                                    overflow: 'visible',
                                                    px: 1.5,
                                                    whiteSpace: 'nowrap',
                                                    textAlign: getColumnAlignment(header.column, compactTable),
                                                },
                                            } : {}),
                                        }}
                                    >
                                        {header.isPlaceholder ? null : (
                                            <TableHeaderLabel header={header} compactTable={compactTable} />
                                        )}
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableHead>
                    <TableBody>
                        {table.getRowModel().rows.map((row) => (
                            <TableRow
                                key={row.id}
                                hover
                                sx={{
                                    height: compactTable ? 'auto' : 52,
                                    '&:nth-of-type(even)': { bgcolor: 'color-mix(in srgb, var(--ui-surface-muted) 38%, var(--ui-surface))' },
                                    '&:hover': { bgcolor: 'color-mix(in srgb, var(--ui-accent-50) 65%, var(--ui-surface))' },
                                    ...(compactTable ? {
                                        '@media (min-width:1024px)': { height: 52 },
                                    } : {}),
                                }}
                            >
                                {row.getVisibleCells().map((cell) => (
                                    <TableCell
                                        key={cell.id}
                                        align={getColumnAlignment(cell.column, compactTable)}
                                        className={compactTable && isActionColumn(cell.column) ? 'responsive-table-action-cell' : undefined}
                                        sx={{
                                            width: compactTable ? `${(getCompactColumnSize(cell.column) / compactTotalColumnSize) * 100}%` : cell.column.getSize(),
                                            minWidth: 0,
                                            maxWidth: compactTable ? `${(getCompactColumnSize(cell.column) / compactTotalColumnSize) * 100}%` : '100%',
                                            height: compactTable ? 'auto' : 52,
                                            overflow: compactTable && isActionColumn(cell.column) ? 'visible' : 'hidden',
                                            overflowWrap: compactTable ? 'normal' : 'normal',
                                            px: compactTable ? (isActionColumn(cell.column) ? 0.1 : 0.3) : 1.5,
                                            py: compactTable ? 0.55 : 0.5,
                                            verticalAlign: 'middle',
                                            color: 'text.secondary',
                                            fontSize: compactTable ? '0.62rem' : '0.8125rem',
                                            lineHeight: compactTable ? 1.38 : 1.5,
                                            letterSpacing: 0,
                                            textAlign: getColumnAlignment(cell.column, compactTable),
                                            ...(compactTable ? {
                                                '@media (min-width:640px)': {
                                                    px: isActionColumn(cell.column) ? 0.2 : 0.6,
                                                    py: 0.68,
                                                    fontSize: '0.7rem',
                                                },
                                                '@media (min-width:1024px)': {
                                                    width: cell.column.getSize(),
                                                    maxWidth: '100%',
                                                    height: 52,
                                                    overflowWrap: 'normal',
                                                    px: 1.5,
                                                    fontSize: '0.8125rem',
                                                    lineHeight: 1.5,
                                                    textAlign: getColumnAlignment(cell.column, compactTable),
                                                },
                                            } : {}),
                                        }}
                                    >
                                        <Box
                                            className="responsive-table-cell-content"
                                            sx={{
                                                display: 'block',
                                                textAlign: getColumnAlignment(cell.column, compactTable),
                                                minWidth: 0,
                                                maxWidth: '100%',
                                                overflow: 'hidden',
                                            }}
                                        >
                                            {flexRender(cell.column.columnDef.cell, cell.getContext())}
                                        </Box>
                                    </TableCell>
                                ))}
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </TableContainer>

            <Box
                sx={{
                    display: compactTable ? 'none' : 'grid',
                    gap: 1.5,
                    '@media (min-width:768px)': { display: 'none' },
                }}
            >
                {table.getRowModel().rows.map((row) => (
                    <Card
                        variant="outlined"
                        role="article"
                        key={row.id}
                        sx={{
                            p: 2,
                            borderColor: 'divider',
                            borderRadius: '16px',
                            bgcolor: 'color-mix(in srgb, var(--ui-surface-muted) 84%, var(--ui-surface))',
                            boxShadow: '0 4px 12px rgb(var(--ui-shadow) / 0.05)',
                        }}
                    >
                        <Box component="dl" sx={{ display: 'grid', gap: 1.5, m: 0 }}>
                            {row.getVisibleCells().map((cell) => {
                                const header = cell.column.columnDef.header;
                                const isAction = isActionColumn(cell.column);

                                if (isAction) {
                                    return (
                                        <Box
                                            key={cell.id}
                                            sx={{
                                                gridColumn: '1 / -1',
                                                borderTop: '1px solid',
                                                borderColor: 'divider',
                                                pt: 1.5,
                                                mt: 0.5,
                                            }}
                                        >
                                            <Box component="dd" sx={{ minWidth: 0, m: 0, overflow: 'visible', color: 'text.primary' }}>
                                                {flexRender(cell.column.columnDef.cell, cell.getContext())}
                                            </Box>
                                        </Box>
                                    );
                                }

                                return (
                                    <Box
                                        key={cell.id}
                                        sx={{
                                            display: 'grid',
                                            gridTemplateColumns: 'minmax(0, .75fr) minmax(0, 1.25fr)',
                                            gap: 1.5,
                                            alignItems: 'start',
                                        }}
                                    >
                                        <Typography component="dt" variant="caption" color="text.secondary" sx={{ fontWeight: 700, fontSize: '0.8125rem' }}>
                                            {typeof header === 'string' ? header : ''}
                                        </Typography>
                                        <Box component="dd" sx={{ minWidth: 0, m: 0, overflow: 'hidden', color: 'text.primary', fontSize: '0.8125rem', lineHeight: 1.5 }}>
                                            {flexRender(cell.column.columnDef.cell, cell.getContext())}
                                        </Box>
                                    </Box>
                                );
                            })}
                        </Box>
                    </Card>
                ))}
            </Box>

            {showPagination && <Pagination
                currentPage={table.getState().pagination.pageIndex + 1}
                totalPages={table.getPageCount()}
                totalItems={data.length}
                pageSize={table.getState().pagination.pageSize}
                onPageChange={(nextPage) => table.setPageIndex(nextPage - 1)}
                onPageSizeChange={(nextPageSize) => {
                    table.setPageSize(nextPageSize);
                    table.setPageIndex(0);
                }}
            />}
        </Box>
    );
}
