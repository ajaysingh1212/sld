import { createReplacementWizard } from './replacement-form.js';
import { createDashboardExplorer } from './dashboard.js';
import { createTerritoryExplorer } from './territory-dashboard.js';
import { createSalesReturnEditor } from './sales-return-form.js';
import { createActivationWizard } from './activation-form.js';
import { installSearchableSelects } from './searchable-select.js';
import { createPermissionMatrix } from './permissions.js';
import { createContactsEditor, createPartyWizard } from './party-form.js';
import { createItemWizard, createStockEntry } from './item-form.js';
import { createInvoiceEditor, createPaymentEditor, createPurchaseReturnEditor } from './invoice-form.js';

const fontStacks = {
    instrument: "'Instrument Sans', 'Segoe UI', sans-serif",
    system: "'Segoe UI', system-ui, sans-serif",
    arial: "Arial, Helvetica, sans-serif",
    serif: "Georgia, 'Times New Roman', serif",
    mono: "'Courier New', ui-monospace, monospace",
};

function applyTypography({ fontSize, fontFamily }) {
    if ([14, 16, 18, 20, 22].includes(Number(fontSize))) {
        document.documentElement.style.setProperty('--panel-font-size', Number(fontSize) + 'px');
    }
    if (Object.hasOwn(fontStacks, fontFamily)) {
        document.documentElement.style.setProperty('--panel-font-family', fontStacks[fontFamily]);
    }
}

document.addEventListener('panel-typography-changed', event => applyTypography(event.detail));

document.addEventListener('alpine:init', () => {
    window.Alpine.data('dashboardExplorer', createDashboardExplorer);
    window.Alpine.data('territoryExplorer', createTerritoryExplorer);
    window.Alpine.data('replacementWizard', createReplacementWizard);
    window.Alpine.data('salesReturnEditor', createSalesReturnEditor);
    window.Alpine.data('activationWizard', createActivationWizard);
    window.Alpine.data('contactsEditor', createContactsEditor);
    window.Alpine.data('partyWizard', createPartyWizard);
    window.Alpine.data('itemWizard', createItemWizard);
    window.Alpine.data('invoiceEditor', createInvoiceEditor);
    window.Alpine.data('paymentEditor', createPaymentEditor);
    window.Alpine.data('purchaseReturnEditor', createPurchaseReturnEditor);
    window.Alpine.data('stockEntry', createStockEntry);
    window.Alpine.data('permissionMatrix', createPermissionMatrix);
    window.Alpine.data('panelTypography', () => ({
        previewSize(value) { applyTypography({ fontSize: value }); },
        previewFamily(value) { applyTypography({ fontFamily: value }); },
    }));
    window.Alpine.data('sldWorkspace', () => ({
        layout: 'left',
        color: 'violet',
        wide: false,
        settingsOpen: false,
        mobileOpen: false,
        init() {
            try {
                const saved = JSON.parse(localStorage.getItem('sld.appearance') || '{}');
                this.layout = ['left', 'right', 'top', 'bottom', 'floating'].includes(saved.layout) ? saved.layout : 'left';
                this.color = ['violet', 'blue', 'emerald', 'rose', 'amber'].includes(saved.color) ? saved.color : 'violet';
                this.wide = saved.wide === true;
            } catch {}
            const save = () => {
                try {
                    localStorage.setItem('sld.appearance', JSON.stringify({ layout: this.layout, color: this.color, wide: this.wide }));
                } catch {}
            };
            this.$watch('layout', save);
            this.$watch('color', save);
            this.$watch('wide', save);
        },
    }));
});

installSearchableSelects();
