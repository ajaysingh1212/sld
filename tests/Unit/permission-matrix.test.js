import test from 'node:test';
import assert from 'node:assert/strict';
import { createPermissionMatrix } from '../../resources/js/permissions.js';

function editor(options = {}) {
    return createPermissionMatrix({
        rows: [
            { key: 'items', label: 'Items', section: 'Catalog', actions: ['view', 'create', 'edit', 'delete'] },
            { key: 'parties', label: 'Parties', section: 'Catalog', actions: ['view', 'create', 'edit', 'delete'] },
            { key: 'current-stocks', label: 'Current stocks', section: 'Inventory', actions: ['view'] },
            { key: 'roles', label: 'Roles', section: 'Administration', actions: [] },
        ],
        ...options,
    });
}

test('project selection grants every permitted action and skips reserved or read-only actions', () => {
    const matrix = editor();
    matrix.setAll(true);
    assert.equal(matrix.selectedCount(), 9);
    assert.equal(matrix.allSelected(), true);
    assert.deepEqual(matrix.selected['current-stocks'], ['view']);
    assert.deepEqual(matrix.selected.roles, []);
    matrix.setAll(false);
    assert.equal(matrix.selectedCount(), 0);
    assert.equal(matrix.allSelected(), false);
});

test('menu selection is isolated and module changes update parent partial states', () => {
    const matrix = editor();
    matrix.setRows(matrix.keys('Catalog'), true);
    assert.equal(matrix.allSelected(matrix.keys('Catalog')), true);
    assert.equal(matrix.someSelected(), true);
    assert.deepEqual(matrix.selected['current-stocks'], []);
    matrix.selected.items = ['view'];
    assert.equal(matrix.allSelected(matrix.keys('Catalog')), false);
    assert.equal(matrix.someSelected(matrix.keys('Catalog')), true);
    matrix.setRows(['items'], false);
    assert.deepEqual(matrix.selected.parties, ['view', 'create', 'edit', 'delete']);
});

test('column selection respects available actions and stays synchronized with row selection', () => {
    const matrix = editor();
    matrix.setColumn('edit', true);
    assert.equal(matrix.columnAll('edit'), true);
    assert.deepEqual(matrix.selected['current-stocks'], []);
    matrix.selected.items = [];
    assert.equal(matrix.columnSome('edit'), true);
    matrix.setColumn('edit', false);
    assert.equal(matrix.columnSome('edit'), false);
});

test('bulk user overrides explicitly apply both grants and complete denial', () => {
    const matrix = editor({ overrides: true });
    matrix.setRows(['items'], true);
    assert.deepEqual(matrix.enabled, ['items']);
    assert.equal(matrix.allSelected(['items']), true);
    matrix.setRows(['items'], false);
    assert.deepEqual(matrix.enabled, ['items']);
    assert.deepEqual(matrix.selected.items, []);
    assert.equal(matrix.selectedCount(), 0);
});

test('existing grants initialize correctly and search matches menu headings and modules', () => {
    const matrix = editor({ initial: { items: ['view', 'create', 'edit', 'delete'], 'current-stocks': ['view', 'delete'] } });
    assert.equal(matrix.allSelected(['items']), true);
    assert.equal(matrix.someSelected(), true);
    assert.deepEqual(matrix.selected['current-stocks'], ['view']);
    matrix.search = 'INVENTORY';
    assert.equal(matrix.sectionMatches('Catalog'), false);
    assert.equal(matrix.matches('current-stocks'), true);
});
