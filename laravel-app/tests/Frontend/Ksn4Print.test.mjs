import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildKsn4OptionsPath,
    buildKsn4SignedUrlPath,
    resolveEffectiveGroup,
    resolveEffectiveSubject,
    summarizeKsn4Selection,
} from '../../resources/js/features/learning/ksn4Model.ts';

test('ksn4 path builders encode term, level, group, mode, layout, and score flags cleanly', () => {
    assert.equal(
        buildKsn4OptionsPath({ term: '2/2569', level: '1', group: '210014' }),
        '/api/v1/learning/scores/ksn4/options?term=2%2F2569&level=1&group=210014',
    );
    assert.equal(
        buildKsn4OptionsPath({ term: 'all', level: '', group: '' }),
        '/api/v1/learning/scores/ksn4/options',
    );

    assert.equal(
        buildKsn4SignedUrlPath({
            mode: 'subject',
            term: '2/2569',
            level: '1',
            group: '210014',
            subjectCode: 'ทช11002',
            layout: 'full',
            includeScores: true,
        }, 'inline'),
        '/api/v1/learning/scores/ksn4/signed-url?mode=subject&term=2%2F2569&level=1&group=210014&subject_code=%E0%B8%97%E0%B8%8A11002&layout=full&include_scores=1&disposition=inline',
    );

    // group_all mode omits subject_code and passes include_scores=0 when unchecked.
    assert.equal(
        buildKsn4SignedUrlPath({
            mode: 'group_all',
            term: '2/2569',
            level: '2',
            group: '210014',
            subjectCode: 'พค21001',
            layout: 'compact',
            includeScores: false,
        }, 'attachment'),
        '/api/v1/learning/scores/ksn4/signed-url?mode=group_all&term=2%2F2569&level=2&group=210014&layout=compact&include_scores=0&disposition=attachment',
    );
});

test('effective group and subject resolution adapts to teacher single-group and group_all mode', () => {
    const groups = [
        { code: '210014', name: 'มารวิชัย', label: '210014 มารวิชัย', student_count: 10 },
        { code: '210015', name: 'บ้านแพน', label: '210015 บ้านแพน', student_count: 8 },
    ];
    assert.equal(resolveEffectiveGroup('', groups, 'subject'), '');
    assert.equal(resolveEffectiveGroup('', groups, 'group_all'), '210014');
    assert.equal(resolveEffectiveGroup('', [groups[0]], 'subject'), '210014');
    assert.equal(resolveEffectiveGroup('210015', groups, 'group_all'), '210015');

    const subjects = [
        { code: 'ทช11002', name: 'สุขศึกษา พลศึกษา', student_count: 8, group_count: 1 },
        { code: 'พค11001', name: 'คณิตศาสตร์', student_count: 20, group_count: 2 },
    ];
    assert.equal(resolveEffectiveSubject('', subjects), 'ทช11002');
    assert.equal(resolveEffectiveSubject('พค11001', subjects), 'พค11001');
    assert.equal(resolveEffectiveSubject('UNKNOWN', subjects), 'ทช11002');
});

test('selection summary computes booklet and page estimates and enforces required fields', () => {
    const subjects = [
        { code: 'ทช11002', name: 'สุขศึกษา พลศึกษา', student_count: 8, group_count: 1 },
        { code: 'พค11001', name: 'คณิตศาสตร์', student_count: 22, group_count: 2 },
    ];

    const groupAllFull = summarizeKsn4Selection({
        mode: 'group_all', term: '2/2569', level: '1', group: '210014',
        subjectCode: '', layout: 'full', includeScores: true,
    }, subjects);
    assert.equal(groupAllFull.valid, true);
    assert.equal(groupAllFull.bookletCount, 2);
    assert.equal(groupAllFull.studentCount, 30);
    // Subject 1: 3 base + 1 score page = 4; Subject 2 (22 students > 18): 3 base + 2 score pages = 5 => total 9
    assert.equal(groupAllFull.estimatedPages, 9);

    const singleCompact = summarizeKsn4Selection({
        mode: 'subject', term: '2/2569', level: '1', group: '210014',
        subjectCode: 'ทช11002', layout: 'compact', includeScores: true,
    }, subjects);
    assert.equal(singleCompact.valid, true);
    assert.equal(singleCompact.bookletCount, 1);
    assert.equal(singleCompact.estimatedPages, 2);

    const missingGroup = summarizeKsn4Selection({
        mode: 'group_all', term: '2/2569', level: '1', group: '',
        subjectCode: '', layout: 'full', includeScores: true,
    }, subjects);
    assert.equal(missingGroup.valid, false);
    assert.match(missingGroup.reason ?? '', /กลุ่มเรียน/);
});
