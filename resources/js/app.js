document.addEventListener('alpine:init', () => {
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
