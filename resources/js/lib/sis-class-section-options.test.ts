import { describe, expect, it } from 'vitest';
import {
    resolveSisClassId,
    resolveSisClassKey,
    resolveSisSectionCode,
    resolveSisSectionId,
} from '@/lib/sis-class-section-options';

describe('resolveSisClassId', () => {
    const classes = [
        { id: 1, code: 'CLS-1', name: 'الأول', grade_level_id: 1 },
        { id: 2, code: 'CLS-2', name: 'الثاني', grade_level_id: 1 },
    ];

    it('resolves Arabic class labels', () => {
        expect(resolveSisClassId('1', classes)).toBe(1);
        expect(resolveSisClassId('2', classes)).toBe(2);
    });

    it('returns null when class is missing', () => {
        expect(resolveSisClassId('3', classes)).toBeNull();
    });
});

describe('classes per specialization (codes follow the classes, not the grades)', () => {
    // As the school has them: CLS-3 is «الأول» of a second specialization, «الثالث» comes later.
    const classes = [
        { id: 1, code: 'CLS-1', name: 'الأول', grade_level_id: 1 },
        { id: 2, code: 'CLS-2', name: 'الثاني', grade_level_id: 2 },
        { id: 3, code: 'CLS-3', name: 'الأول', grade_level_id: 1 },
        { id: 4, code: 'CLS-4', name: 'الثاني', grade_level_id: 2 },
        { id: 5, code: 'CLS-5', name: 'الثالث', grade_level_id: 3 },
    ];

    it('picks «الثالث» by its name, not the class coded CLS-3', () => {
        expect(resolveSisClassId('3', classes)).toBe(5);
        expect(classes.find((item) => item.id === resolveSisClassId('3', classes))?.grade_level_id).toBe(3);
    });

    it('gives every class the key of its own name', () => {
        expect(resolveSisClassKey(3, classes)).toBe('1');
        expect(resolveSisClassKey(4, classes)).toBe('2');
        expect(resolveSisClassKey(5, classes)).toBe('3');
    });
});

describe('resolveSisSectionId', () => {
    const sections = [
        { id: 1, class_id: 1, code: 'SEC-A', name: 'شعبة أ' },
        { id: 2, class_id: 1, code: 'SEC-B', name: 'ب' },
        { id: 3, class_id: 2, code: 'SEC-2A', name: 'أ' },
    ];

    it('maps Latin A/B to Arabic section names and codes', () => {
        expect(resolveSisSectionId('A', 1, sections)).toBe(1);
        expect(resolveSisSectionId('B', 1, sections)).toBe(2);
        expect(resolveSisSectionId('A', 2, sections)).toBe(3);
    });

    it('returns null when section is missing for the class', () => {
        expect(resolveSisSectionId('C', 1, sections)).toBeNull();
    });
});

describe('resolveSisSectionCode', () => {
    const sections = [
        { id: 1, class_id: 1, code: 'SEC-A', name: 'شعبة أ' },
        { id: 2, class_id: 1, code: 'SEC-B', name: 'ب' },
    ];

    it('maps persisted sections back to A/B/C', () => {
        expect(resolveSisSectionCode(1, sections)).toBe('A');
        expect(resolveSisSectionCode(2, sections)).toBe('B');
        expect(resolveSisSectionCode(99, sections)).toBe('');
    });
});
