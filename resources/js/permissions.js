export function createPermissionMatrix({ rows, initial = {}, overrides = false, enabled = [] }) {
    return {
        rows,
        selected: Object.fromEntries(rows.map(row => [row.key, row.actions.filter(action => (initial[row.key] || []).includes(action))])),
        enabled: [...enabled],
        overrides,
        search: '',
        keys(section = null) {
            return this.rows.filter(row => row.actions.length && (section === null || row.section === section)).map(row => row.key);
        },
        allowedKeys(keys, action = null) {
            return keys.filter(key => this.rows.some(row => row.key === key && row.actions.length && (action === null || row.actions.includes(action))));
        },
        allSelected(keys = this.keys()) {
            const available = this.allowedKeys(keys);
            return available.length > 0 && available.every(key => this.rows.find(row => row.key === key).actions.every(action => this.selected[key].includes(action)) && (!this.overrides || this.enabled.includes(key)));
        },
        someSelected(keys = this.keys()) {
            return this.allowedKeys(keys).some(key => this.selected[key].length > 0 && (!this.overrides || this.enabled.includes(key))) && !this.allSelected(keys);
        },
        enable(key) {
            if (this.overrides && !this.enabled.includes(key)) this.enabled.push(key);
        },
        setRows(keys, checked) {
            this.allowedKeys(keys).forEach(key => {
                this.selected[key] = checked ? [...this.rows.find(row => row.key === key).actions] : [];
                this.enable(key);
            });
        },
        setAll(checked) { this.setRows(this.keys(), checked); },
        columnAll(action) {
            const keys = this.allowedKeys(this.keys(), action);
            return keys.length > 0 && keys.every(key => this.selected[key].includes(action) && (!this.overrides || this.enabled.includes(key)));
        },
        columnSome(action) {
            return this.allowedKeys(this.keys(), action).some(key => this.selected[key].includes(action) && (!this.overrides || this.enabled.includes(key))) && !this.columnAll(action);
        },
        setColumn(action, checked) {
            this.allowedKeys(this.keys(), action).forEach(key => {
                this.selected[key] = checked ? [...new Set([...this.selected[key], action])] : this.selected[key].filter(value => value !== action);
                this.enable(key);
            });
        },
        matches(key) {
            const row = this.rows.find(row => row.key === key);
            return (row.label + ' ' + row.section).toLowerCase().includes(this.search.trim().toLowerCase());
        },
        sectionMatches(section) { return this.rows.some(row => row.section === section && this.matches(row.key)); },
        selectedCount() {
            return this.keys().reduce((count, key) => count + ((!this.overrides || this.enabled.includes(key)) ? this.selected[key].length : 0), 0);
        },
        totalCount() { return this.rows.reduce((count, row) => count + row.actions.length, 0); },
    };
}
