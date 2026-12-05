import Alpine from 'alpinejs';

const rupees = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });
const units = new Intl.NumberFormat('en-IN', { maximumFractionDigits: 3 });
let installPrompt;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
});

function savePreference(key, value) {
    try {
        localStorage.setItem(key, value);
    } catch {
        // The setting still applies to the current page.
    }
}

function getPreference(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

Alpine.data('shell', () => ({
    dark: getPreference('munim360-theme') === 'dark',
    collapsed: getPreference('munim360-sidebar') === 'collapsed',
    mobileNav: false,
    installed: window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
    online: navigator.onLine,

    init() {
        window.addEventListener('keydown', (event) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                this.openSearch();
            }
            if (event.key === 'Escape') this.mobileNav = false;
        });
        window.addEventListener('appinstalled', () => { this.installed = true; });
        window.addEventListener('online', () => { this.online = true; });
        window.addEventListener('offline', () => { this.online = false; });
    },

    toggleTheme() {
        this.dark = !this.dark;
        savePreference('munim360-theme', this.dark ? 'dark' : 'light');
        document.documentElement.classList.toggle('dark', this.dark);
        window.dispatchEvent(new Event('theme-changed'));
    },

    toggleSidebar() {
        this.collapsed = !this.collapsed;
        savePreference('munim360-sidebar', this.collapsed ? 'collapsed' : 'expanded');
    },

    openDialog(id) {
        const dialog = document.getElementById(id);
        if (dialog && !dialog.open) dialog.showModal();
    },

    openSearch() {
        this.openDialog('workspace-search');
    },

    async installApp() {
        if (!installPrompt) {
            this.openDialog('install-help');
            return;
        }
        const prompt = installPrompt;
        installPrompt = null;
        await prompt.prompt();
        const { outcome } = await prompt.userChoice;
        this.installed = outcome === 'accepted';
    },

    async shareInvoice(button) {
        const url = button.dataset.file;
        if (!navigator.share || !navigator.canShare) {
            window.location.assign(url);
            return;
        }
        button.disabled = true;
        try {
            const response = await fetch(url, { cache: 'no-store' });
            if (!response.ok || !response.headers.get('content-type')?.includes('application/pdf')) throw new Error('PDF unavailable');
            const file = new File([await response.blob()], button.dataset.name, { type: 'application/pdf' });
            if (navigator.canShare({ files: [file] })) {
                await navigator.share({ files: [file], title: button.dataset.name });
            } else {
                window.location.assign(url);
            }
        } catch (error) {
            if (error.name !== 'AbortError') window.location.assign(url);
        } finally {
            button.disabled = false;
        }
    },
}));

const minor = (value, scale = 100) => Math.round((Number(value || 0) + Number.EPSILON) * scale);
const proportion = (value, part, whole) => whole === 0 ? 0 : Math.round(value * (part / whole));

Alpine.data('billing', () => ({
    sale: true,
    products: [],
    cart: [],
    search: '',
    category: '',
    discount: '',
    taxOverride: '',
    mode: 'cash',
    paid: '',
    error: '',
    busy: false,

    init() {
        this.sale = this.$el.dataset.sale === '1';
        this.products = JSON.parse(this.$el.dataset.products);
    },

    get results() {
        const query = this.search.trim().toLowerCase();
        return this.products.filter((product) => {
            const match = [product.name, product.sku, product.barcode].some((value) => String(value ?? '').toLowerCase().includes(query));
            return match && (!this.category || String(product.category_id) === this.category);
        });
    },

    money: (paise) => rupees.format((paise || 0) / 100),
    quantity: (millis) => units.format(millis / 1000),

    scan() {
        const query = this.search.trim().toLowerCase();
        if (!query) return;
        const product = this.products.find(({ sku, barcode }) => [sku, barcode].some((value) => String(value ?? '').toLowerCase() === query));
        if (product && this.add(product)) this.search = '';
    },

    add(product) {
        const existing = this.cart.find((line) => line.product.id === product.id);
        if (existing) return this.change(existing, 1);
        if (this.cart.length >= 100) {
            this.error = 'A bill can contain up to 100 different products.';
            return false;
        }
        const max = this.sale ? product.stock / 1000 : 1000000;
        if (max <= 0) {
            this.error = 'This product is out of stock.';
            return false;
        }
        this.error = '';
        this.cart.push({ product, quantity: Math.min(1, max), price: product.purchase_price / 100 });
        return true;
    },

    change(line, delta) {
        const max = this.sale ? line.product.stock / 1000 : 1000000;
        const target = Math.max(0, minor(Number(line.quantity || 0) + delta, 1000) / 1000);
        const next = Math.min(max, target);
        if (next === 0) {
            this.cart.splice(this.cart.indexOf(line), 1);
        } else {
            line.quantity = next;
        }
        this.error = target > max ? 'Available stock reached.' : '';
        return target <= max;
    },

    clear() {
        this.cart = [];
        this.discount = '';
        this.taxOverride = '';
        this.paid = '';
        this.mode = 'cash';
        this.error = '';
    },

    lineSubtotal(line) {
        const price = this.sale ? Number(line.product.selling_price) : minor(line.price);
        return proportion(price, minor(line.quantity, 1000), 1000);
    },

    get subtotal() {
        return this.cart.reduce((sum, line) => sum + this.lineSubtotal(line), 0);
    },

    get validDiscount() {
        return Math.min(this.subtotal, minor(this.discount));
    },

    get tax() {
        const subtotal = this.subtotal;
        const discount = this.validDiscount;
        let cumulative = 0;
        let allocated = 0;
        return this.cart.reduce((sum, line) => {
            const net = this.lineSubtotal(line);
            cumulative += net;
            const runningDiscount = proportion(discount, cumulative, subtotal);
            const taxable = net - (runningDiscount - allocated);
            allocated = runningDiscount;
            const rate = this.taxOverride === '' ? Number(line.product.tax_rate) : minor(this.taxOverride);
            return sum + proportion(taxable, rate, 10000);
        }, 0);
    },

    get total() {
        return this.subtotal - this.validDiscount + this.tax;
    },

    get due() {
        const paid = this.mode === 'credit' ? 0 : (this.paid === '' ? this.total : minor(this.paid));
        return Math.max(0, this.total - paid);
    },

    async submit(form) {
        if (this.busy || !this.cart.length || !navigator.onLine) return;
        if (minor(this.discount) > this.subtotal) {
            this.error = 'The discount exceeds the subtotal.';
            return;
        }
        this.error = '';
        this.busy = true;
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form),
            });
            if (response.status === 419 || response.status === 401) {
                this.error = 'Your session has expired. Sign in again before saving this bill.';
                return;
            }
            const result = await response.json();
            if (!response.ok) {
                this.error = Object.values(result.errors || {})[0]?.[0] || 'The bill could not be saved.';
                return;
            }
            window.location.assign(result.url);
        } catch {
            this.error = 'Could not reach the server. You can retry this bill.';
        } finally {
            this.busy = false;
        }
    },
}));

async function mountCharts() {
    const nodes = document.querySelectorAll('[data-chart]');
    if (!nodes.length) return;
    const { default: ApexCharts } = await import('apexcharts');
    for (const node of nodes) {
        const { labels, series } = JSON.parse(node.dataset.chart);
        const axisValue = (value) => {
            if (Math.abs(value) >= 100000) return '₹' + Number((value / 100000).toFixed(1)) + 'L';
            if (Math.abs(value) >= 1000) return '₹' + Number((value / 1000).toFixed(1)) + 'k';
            return '₹' + Number(value.toFixed(0));
        };
        const theme = () => {
            const style = getComputedStyle(document.documentElement);
            return {
                theme: { mode: document.documentElement.classList.contains('dark') ? 'dark' : 'light' },
                chart: { foreColor: style.getPropertyValue('--muted').trim(), background: 'transparent' },
                grid: { borderColor: style.getPropertyValue('--border').trim(), strokeDashArray: 4 },
            };
        };
        const options = theme();
        const chart = new ApexCharts(node, {
            ...options,
            chart: {
                ...options.chart, type: 'area', height: 238,
                toolbar: { show: false }, zoom: { enabled: false },
                fontFamily: 'Plus Jakarta Sans Variable, sans-serif',
                animations: { enabled: !window.matchMedia('(prefers-reduced-motion: reduce)').matches },
            },
            series,
            colors: ['#6356ee', '#76cfd3'],
            fill: { type: 'gradient', gradient: { shadeIntensity: 0, opacityFrom: .33, opacityTo: .035, stops: [0, 100] } },
            stroke: { curve: 'smooth', width: [2.6, 2.2] },
            dataLabels: { enabled: false },
            legend: { show: false },
            markers: { size: labels.length === 1 ? 4 : 0 },
            xaxis: { categories: labels, axisBorder: { show: false }, axisTicks: { show: false }, labels: { style: { fontSize: '11px' } } },
            yaxis: { tickAmount: 4, labels: { formatter: axisValue, style: { fontSize: '11px' }, minWidth: 40 } },
            tooltip: { shared: true, intersect: false, y: { formatter: (value) => rupees.format(value) } },
        });
        node.replaceChildren();
        await chart.render();
        window.addEventListener('theme-changed', () => chart.updateOptions(theme()));
    }
}

Alpine.start();

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('#page-dialogs form[method="post"]')) return;
    event.preventDefault();
    if (form.dataset.saving) return;
    form.dataset.saving = 'true';
    const button = event.submitter;
    if (button) button.disabled = true;
    let error = form.querySelector('[data-form-error]');
    if (!error) {
        error = document.createElement('p');
        error.className = 'error-text';
        error.setAttribute('role', 'alert');
        error.dataset.formError = '';
        form.append(error);
    }
    error.textContent = '';

    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: new FormData(form),
        });
        if (response.status === 422) {
            const result = await response.json();
            error.textContent = Object.values(result.errors || {})[0]?.[0] || 'Review the information and try again.';
            return;
        }
        if (!response.ok) {
            error.textContent = [401, 419].includes(response.status)
                ? 'Your session has expired. Sign in again to save changes.'
                : 'The changes could not be saved.';
            return;
        }
        if (!response.headers.get('content-type')?.includes('text/html')) {
            window.location.reload();
            return;
        }
        const updated = new DOMParser().parseFromString(await response.text(), 'text/html');
        const main = document.getElementById('main-content');
        if (!updated.getElementById(main.id)) {
            window.location.assign(response.url);
            return;
        }
        form.closest('dialog')?.close();
        for (const id of ['main-content', 'workspace-notices', 'page-dialogs']) {
            document.getElementById(id).replaceChildren(...updated.getElementById(id).childNodes);
        }
        main.focus({ preventScroll: true });
    } catch {
        error.textContent = 'Could not reach the server. Check your connection before trying again.';
    } finally {
        delete form.dataset.saving;
        if (button) button.disabled = false;
    }
});

mountCharts().catch(() => {
    document.querySelectorAll('.chart-skeleton').forEach((node) => {
        node.className = 'empty-state';
        node.textContent = 'The chart is unavailable.';
    });
});

if ('serviceWorker' in navigator && import.meta.env.PROD) {
    navigator.serviceWorker.register('/sw.js').catch((error) => console.warn('Munim360 service worker:', error));
}
