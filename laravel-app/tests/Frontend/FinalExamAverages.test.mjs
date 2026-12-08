import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildComparisonRows,
    defaultAverageSortDirection,
    defaultComparisonSortDirection,
    filterComparisonRows,
    pickDefaultComparisonTerms,
    sortAverageRows,
    sortComparisonRows,
    summarizeComparison,
    termSortKey,
    toggleSortState,
} from '../../resources/js/features/learning/finalExamAveragesModel.ts';

const sampleRows = [
    {
        term: '2/2568',
        level: 1,
        level_label: 'ประถมศึกษา',
        subject_code: 'ทช11001',
        subject_name: 'เศรษฐกิจพอเพียง',
        subject_type: 'compulsory',
        exam_count: 1,
        average_final_score: 33.0,
    },
    {
        term: '2/2568',
        level: 1,
        level_label: 'ประถมศึกษา',
        subject_code: 'สค11003',
        subject_name: 'การพัฒนาตนเอง ชุมชน สังคม',
        subject_type: 'compulsory',
        exam_count: 24,
        average_final_score: 17.17,
    },
    {
        term: '1/2569',
        level: 2,
        level_label: 'มัธยมศึกษาตอนต้น',
        subject_code: 'พว21001',
        subject_name: 'วิทยาศาสตร์',
        subject_type: 'elective',
        exam_count: 20,
        average_final_score: 25.5,
    },
    {
        term: '1/2568',
        level: 3,
        level_label: 'มัธยมศึกษาตอนปลาย',
        subject_code: 'อช31001',
        subject_name: 'ช่องทางการขยายอาชีพ',
        subject_type: null,
        exam_count: 5,
        average_final_score: 25.5,
    },
];

test('sorts average rows numerically descending and ascending with stable tie-breaking', () => {
    const firstSort = toggleSortState(null, 'average_final_score', defaultAverageSortDirection('average_final_score'));
    assert.deepEqual(firstSort, { key: 'average_final_score', direction: 'descending' });

    const desc = sortAverageRows(sampleRows, firstSort);
    assert.deepEqual(
        desc.map((row) => [row.subject_code, row.average_final_score]),
        [
            ['ทช11001', 33],
            ['พว21001', 25.5],
            ['อช31001', 25.5],
            ['สค11003', 17.17],
        ],
    );

    const toggled = toggleSortState(firstSort, 'average_final_score', defaultAverageSortDirection('average_final_score'));
    assert.deepEqual(toggled, { key: 'average_final_score', direction: 'ascending' });

    const asc = sortAverageRows(sampleRows, toggled);
    assert.deepEqual(
        asc.map((row) => row.subject_code),
        ['สค11003', 'พว21001', 'อช31001', 'ทช11001'],
    );
});

test('sorts academic terms chronologically rather than lexicographically', () => {
    assert.ok(termSortKey('1/2569') > termSortKey('2/2568'));
    assert.ok(termSortKey('2/2568') > termSortKey('1/2568'));

    const newestFirst = sortAverageRows(sampleRows, { key: 'term', direction: 'descending' });
    assert.deepEqual(
        newestFirst.map((row) => row.term),
        ['1/2569', '2/2568', '2/2568', '1/2568'],
    );

    const oldestFirst = sortAverageRows(sampleRows, { key: 'term', direction: 'ascending' });
    assert.deepEqual(
        oldestFirst.map((row) => row.term),
        ['1/2568', '2/2568', '2/2568', '1/2569'],
    );
});

test('sorts exam counts and keeps unknown subject types at the end', () => {
    const byCount = sortAverageRows(sampleRows, { key: 'exam_count', direction: 'descending' });
    assert.deepEqual(byCount.map((row) => row.exam_count), [24, 20, 5, 1]);

    const byTypeAsc = sortAverageRows(sampleRows, { key: 'subject_type', direction: 'ascending' });
    assert.deepEqual(byTypeAsc.map((row) => row.subject_type), ['compulsory', 'compulsory', 'elective', null]);

    const byTypeDesc = sortAverageRows(sampleRows, { key: 'subject_type', direction: 'descending' });
    assert.deepEqual(byTypeDesc.map((row) => row.subject_type), ['elective', 'compulsory', 'compulsory', null]);
});

test('picks chronological default comparison terms', () => {
    const terms = ['1/2569', '2/2568', '1/2568'];

    assert.deepEqual(pickDefaultComparisonTerms(terms, '1/2569'), {
        baseTerm: '2/2568',
        compareTerm: '1/2569',
    });
    assert.deepEqual(pickDefaultComparisonTerms(terms, '2/2568'), {
        baseTerm: '1/2568',
        compareTerm: '2/2568',
    });
    assert.deepEqual(pickDefaultComparisonTerms(terms, '1/2568'), {
        baseTerm: '1/2568',
        compareTerm: '2/2568',
    });
    assert.deepEqual(pickDefaultComparisonTerms(terms, 'all'), {
        baseTerm: '2/2568',
        compareTerm: '1/2569',
    });
    assert.equal(pickDefaultComparisonTerms(['1/2569'], '1/2569'), null);
});

test('builds term comparisons with higher, lower, equal, and single-term statuses', () => {
    const baseTermRows = [
        {
            term: '2/2568',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'พว11001',
            subject_name: 'วิทยาศาสตร์',
            subject_type: 'compulsory',
            exam_count: 20,
            average_final_score: 19.85,
        },
        {
            term: '2/2568',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'สค11001',
            subject_name: 'สังคมศึกษา',
            subject_type: 'compulsory',
            exam_count: 24,
            average_final_score: 24.5,
        },
        {
            term: '2/2568',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'อช11001',
            subject_name: 'ช่องทางการประกอบอาชีพ',
            subject_type: 'compulsory',
            exam_count: 10,
            average_final_score: 22.0,
        },
        {
            term: '2/2568',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'ทช11001',
            subject_name: 'เศรษฐกิจพอเพียง',
            subject_type: 'compulsory',
            exam_count: 5,
            average_final_score: 30.0,
        },
        {
            term: '2/2568',
            level: 3,
            level_label: 'มัธยมศึกษาตอนปลาย',
            subject_code: 'พว11001',
            subject_name: 'วิทยาศาสตร์ (ม.ปลาย)',
            subject_type: 'compulsory',
            exam_count: 4,
            average_final_score: 28.0,
        },
    ];

    const compareTermRows = [
        {
            term: '1/2569',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'พว11001',
            subject_name: 'วิทยาศาสตร์',
            subject_type: 'compulsory',
            exam_count: 18,
            average_final_score: 23.1,
        },
        {
            term: '1/2569',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'สค11001',
            subject_name: 'สังคมศึกษา',
            subject_type: 'compulsory',
            exam_count: 22,
            average_final_score: 21.25,
        },
        {
            term: '1/2569',
            level: 1,
            level_label: 'ประถมศึกษา',
            subject_code: 'อช11001',
            subject_name: 'ช่องทางการประกอบอาชีพ',
            subject_type: 'compulsory',
            exam_count: 12,
            average_final_score: 22.0,
        },
        {
            term: '1/2569',
            level: 2,
            level_label: 'มัธยมศึกษาตอนต้น',
            subject_code: 'ทร21001',
            subject_name: 'ทักษะการเรียนรู้',
            subject_type: 'compulsory',
            exam_count: 14,
            average_final_score: 26.4,
        },
    ];

    const compared = buildComparisonRows(baseTermRows, compareTermRows);
    const byKey = new Map(compared.map((row) => [row.key, row]));

    assert.equal(byKey.get('1|พว11001')?.status, 'higher');
    assert.equal(byKey.get('1|พว11001')?.difference, 3.25);

    assert.equal(byKey.get('1|สค11001')?.status, 'lower');
    assert.equal(byKey.get('1|สค11001')?.difference, -3.25);

    assert.equal(byKey.get('1|อช11001')?.status, 'equal');
    assert.equal(byKey.get('1|อช11001')?.difference, 0);

    assert.equal(byKey.get('1|ทช11001')?.status, 'base_only');
    assert.equal(byKey.get('1|ทช11001')?.difference, null);

    assert.equal(byKey.get('2|ทร21001')?.status, 'compare_only');
    assert.equal(byKey.get('2|ทร21001')?.difference, null);

    // Same subject code in a different education level stays distinct.
    assert.equal(byKey.get('3|พว11001')?.status, 'base_only');

    const summary = summarizeComparison(compared);
    assert.deepEqual(summary, {
        total: 6,
        matched: 3,
        higher: 1,
        lower: 1,
        equal: 1,
        baseOnly: 2,
        compareOnly: 1,
        singleTerm: 3,
    });

    assert.equal(filterComparisonRows(compared, 'matched').length, 3);
    assert.equal(filterComparisonRows(compared, 'higher').length, 1);
    assert.equal(filterComparisonRows(compared, 'lower').length, 1);
    assert.equal(filterComparisonRows(compared, 'equal').length, 1);
    assert.equal(filterComparisonRows(compared, 'single_term').length, 3);

    // Sorting by difference keeps null (single-term) rows at the bottom in both directions.
    const diffDesc = sortComparisonRows(compared, {
        key: 'difference',
        direction: defaultComparisonSortDirection('difference'),
    });
    assert.deepEqual(
        diffDesc.map((row) => row.difference),
        [3.25, 0, -3.25, null, null, null],
    );

    const diffAsc = sortComparisonRows(compared, {
        key: 'difference',
        direction: 'ascending',
    });
    assert.deepEqual(
        diffAsc.map((row) => row.difference),
        [-3.25, 0, 3.25, null, null, null],
    );

    // Sorting by base or compare learner count defaults to descending with null rows last.
    assert.equal(defaultComparisonSortDirection('base_exam_count'), 'descending');
    assert.equal(defaultComparisonSortDirection('compare_exam_count'), 'descending');

    const byBaseCountDesc = sortComparisonRows(compared, {
        key: 'base_exam_count',
        direction: 'descending',
    });
    assert.deepEqual(
        byBaseCountDesc.map((row) => row.base_exam_count),
        [24, 20, 10, 5, 4, null],
    );

    const byCompareCountDesc = sortComparisonRows(compared, {
        key: 'compare_exam_count',
        direction: 'descending',
    });
    assert.deepEqual(
        byCompareCountDesc.map((row) => row.compare_exam_count),
        [22, 18, 14, 12, null, null],
    );

    const byCompareCountAsc = sortComparisonRows(compared, {
        key: 'compare_exam_count',
        direction: 'ascending',
    });
    assert.deepEqual(
        byCompareCountAsc.map((row) => row.compare_exam_count),
        [12, 14, 18, 22, null, null],
    );
});
