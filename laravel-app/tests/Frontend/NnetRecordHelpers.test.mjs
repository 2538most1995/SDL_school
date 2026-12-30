import assert from 'node:assert/strict';
import test from 'node:test';
import { collectRecordPages, reportSubjectHeaders, subjectCodesForRecord, subjectScoresForReport } from '../../resources/js/features/nnet/recordHelpers.ts';

test('editing imported N-NET results keeps the original level-specific score keys', () => {
    for (const level of [1, 2, 3]) {
        const codes = subjectCodesForRecord(level);
        assert.equal(codes[0], level === 1 ? '111' : level === 2 ? '211' : '411');
        assert.deepEqual(subjectCodesForRecord(level, codes), codes);
    }
    assert.deepEqual(subjectCodesForRecord(2, ['301', '302']), ['301', '302']);
});

test('all-filter export includes records after the first page', async () => {
    const requested = [];
    const records = await collectRecordPages(async (page) => {
        requested.push(page);
        return { items: page === 1 ? [{ id: 1 }, { id: 2 }] : [{ id: 3 }], total: 3, current_page: page, last_page: 2, page_size: 2 };
    });
    assert.deepEqual(requested, [1, 2]);
    assert.deepEqual(records.map((record) => record.id), [1, 2, 3]);
});

test('export refuses changing, duplicated, or incomplete page data', async () => {
    for (const second of [
        { items: [{ id: 3 }], total: 4, current_page: 2, last_page: 2, page_size: 2 },
        { items: [{ id: 2 }], total: 3, current_page: 2, last_page: 2, page_size: 2 },
        { items: [], total: 3, current_page: 2, last_page: 2, page_size: 2 },
    ]) {
        await assert.rejects(collectRecordPages(async (page) => page === 1
            ? { items: [{ id: 1 }, { id: 2 }], total: 3, current_page: 1, last_page: 2, page_size: 2 }
            : second));
    }
});

test('N-NET report reads each exam’s score keys, including zero and missing subjects', () => {
    const older = { education_level: 2, subject_codes: ['201', '202'], subject_scores: { 201: 0, 202: 42 } };
    assert.deepEqual(subjectScoresForReport(older), [0, 42, null, null, null]);
    assert.deepEqual(subjectScoresForReport({ education_level: 2, subject_scores: { 211: 10 } }), [10, null, null, null, null]);
    assert.deepEqual(subjectScoresForReport({ education_level: 1, subject_scores: [0, 22] }), [0, 22, null, null, null]);
});

test('multiple exam periods and partial or mixed code sets have five neutral headings', () => {
    const exam = { education_level: 3, subject_codes: ['401', '402', '403', '404', '405'] };
    const other = { education_level: 3, subject_codes: subjectCodesForRecord(3) };
    const labels = ['สาระที่ 1', 'สาระที่ 2', 'สาระที่ 3', 'สาระที่ 4', 'สาระที่ 5'];
    assert.deepEqual(reportSubjectHeaders([exam, exam], true), exam.subject_codes);
    assert.deepEqual(reportSubjectHeaders([exam], false), labels);
    assert.deepEqual(reportSubjectHeaders([exam, other], true), labels);
    assert.deepEqual(reportSubjectHeaders([{ ...exam, subject_codes: ['401'] }], true), labels);
});
