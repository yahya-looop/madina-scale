<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import Swal from 'sweetalert2';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

type ProcurementTab = 'suppliers' | 'requisitions' | 'orders' | 'receipts' | 'invoices' | 'payments' | 'returns' | 'grni';
interface Props {
    userName?: string;
    userEmail?: string;
    initialTab?: ProcurementTab;
}
interface Supplier {
    id: number;
    supplier_code: string;
    name: string;
    legal_name?: string | null;
    email: string | null;
    phone: string | null;
    tax_number?: string | null;
    status: string;
    credit_days: number;
    contact_person?: string | null;
    address?: string | null;
    city?: string | null;
    country?: string | null;
    payment_terms?: string | null;
    notes?: string | null;
    purchase_orders_count?: number;
}
interface SupplierContact {
    id: number;
    name: string;
    designation: string | null;
    email: string | null;
    phone: string | null;
    is_primary: boolean;
    notes: string | null;
}
interface SupplierDocument {
    id: number;
    category: string;
    original_name: string;
    mime_type: string;
    size: number;
    expires_at: string | null;
    created_at: string | null;
}
interface SupplierProfile extends Supplier {
    contacts: SupplierContact[];
    documents: SupplierDocument[];
    invoices_count: number;
    purchase_orders_count: number;
    purchase_orders: {
        id: number;
        po_number: string;
        order_date: string | null;
        status: string;
        grand_total: string;
        location: string | null;
        revision_no?: number | null;
    }[];
    activity: {
        id: number;
        action: string;
        description: string;
        created_at: string;
    }[];
}
interface Location {
    id: number;
    name: string;
    access_level: string;
}
interface Product {
    id: number;
    name: string;
    sku: string | null;
}
interface Variant {
    id: number;
    product_id: number;
    name: string;
    sku: string;
    product?: { name: string };
}
interface POItem {
    id: number;
    product_id: number | null;
    product_variant_id: number | null;
    description: string | null;
    quantity: string;
    received_quantity: string;
    accepted_quantity: string;
    unit_cost: string;
    discount_amount: string;
    tax_amount: string;
    line_total: string;
    product?: Product | null;
    variant?: Variant | null;
}
interface PurchaseOrderRevision {
    id: number;
    revision_number: number;
    status: string;
    reason: string;
    proposed_data: {
        order_date?: string;
        expected_at?: string | null;
        notes?: string | null;
        items?: RevisionItem[];
    };
    rejection_reason?: string | null;
    submitted_at: string;
    reviewed_at?: string | null;
    creator?: { id: number; name: string };
    reviewer?: { id: number; name: string };
}
interface RevisionItem {
    product_id: number | null;
    product_variant_id: number | null;
    description: string | null;
    quantity: string;
    unit_cost: string;
    discount_amount: string;
    tax_amount: string;
}
interface PurchaseOrder {
    id: number;
    po_number: string;
    supplier_id: number;
    location_id: number;
    status: string;
    grand_total: string;
    order_date?: string;
    expected_at?: string | null;
    currency?: string;
    notes?: string | null;
    revision_no?: number;
    supplier?: Supplier;
    location?: Location;
    items: POItem[];
    revisions?: PurchaseOrderRevision[];
}
interface RequisitionItem {
    id: number;
    product_id: number | null;
    product_variant_id: number | null;
    quantity: string;
    product?: Product | null;
    variant?: Variant | null;
}
interface Requisition {
    id: number;
    requisition_number: string;
    status: string;
    purpose: string | null;
    required_by?: string | null;
    location_id: number;
    location?: Location;
    items: RequisitionItem[];
}
interface Invoice {
    id: number;
    invoice_number: string;
    supplier_id: number;
    purchase_order_id: number;
    status: string;
    grand_total: string;
    paid_total: string;
    supplier?: Supplier;
    purchase_order?: PurchaseOrder;
    items?: {
        purchase_order_item_id: number;
        quantity: string;
        unit_cost: string;
        line_total: string;
    }[];
}
interface Receipt {
    id: number;
    grn_number: string;
    status: string;
    received_date: string;
}
interface Payment {
    id: number;
    payment_number: string;
    amount: string;
    payment_date: string;
    supplier_invoice?: Invoice;
}
interface SupplierReturn {
    id: number;
    supplier_invoice_id: number;
    return_number: string;
    total_amount: string;
    return_date: string;
    items?: { purchase_order_item_id: number; quantity: string }[];
}
interface Overview {
    suppliers: Supplier[];
    requisitions: Requisition[];
    purchase_orders: PurchaseOrder[];
    goods_receipts: Receipt[];
    invoices: Invoice[];
    payments: Payment[];
    returns: SupplierReturn[];
    locations: Location[];
    products: Product[];
    variants: Variant[];
    cash_accounts: { id: number; code: string; name: string }[];
    grni_reconciliation: {
        purchase_order_id: number;
        po_number: string;
        currency: string;
        supplier_name: string;
        location_name: string;
        received_value: string;
        invoiced_value: string;
        outstanding_value: string;
        status: 'matched' | 'unbilled' | 'over_invoiced';
    }[];
    supplier_balances: { supplier_id: number; balance: string }[];
    summary: {
        active_suppliers: number;
        open_purchase_orders: number;
        unpaid_invoices: number;
        outstanding_payable: string;
    };
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
    initialTab: 'suppliers',
});
const loading = ref(false),
    saving = ref(false);
const tab = ref<ProcurementTab>(props.initialTab);
const data = ref<Overview | null>(null);
const registerSearch = ref('');
const registerStatus = ref('all');
const matchesRegisterRow = (row: unknown) => {
    const record = row as Record<string, unknown>;
    const query = registerSearch.value.trim().toLowerCase();
    const status = String(record.status ?? '').toLowerCase();
    const matchesQuery = !query || String(JSON.stringify(row) ?? '').toLowerCase().includes(query);
    const matchesStatus = registerStatus.value === 'all' || status === registerStatus.value;
    return matchesQuery && matchesStatus;
};
const filteredSuppliers = computed(() => (data.value?.suppliers ?? []).filter(matchesRegisterRow));
const filteredRequisitions = computed(() => (data.value?.requisitions ?? []).filter(matchesRegisterRow));
const filteredPurchaseOrders = computed(() => (data.value?.purchase_orders ?? []).filter(matchesRegisterRow));
const filteredReceipts = computed(() => (data.value?.goods_receipts ?? []).filter(matchesRegisterRow));
const filteredInvoices = computed(() => (data.value?.invoices ?? []).filter(matchesRegisterRow));
const filteredPayments = computed(() => (data.value?.payments ?? []).filter(matchesRegisterRow));
const filteredReturns = computed(() => (data.value?.returns ?? []).filter(matchesRegisterRow));
const filteredGrni = computed(() => (data.value?.grni_reconciliation ?? []).filter(matchesRegisterRow));
const recordPreview = ref<{ title: string; entries: { label: string; value: string }[] } | null>(null);
function previewRecord(title: string, record: unknown): void {
    const entries = Object.entries((record ?? {}) as Record<string, unknown>)
        .filter(([key, value]) => !['id', 'created_at', 'updated_at'].includes(key) && value !== null && value !== undefined && typeof value !== 'object')
        .map(([key, value]) => ({
            label: key.replaceAll('_', ' ').replace(/\b\w/g, letter => letter.toUpperCase()),
            value: String(value),
        }));
    recordPreview.value = { title, entries };
}
const matchingRecordCount = computed(() => ({
    suppliers: filteredSuppliers.value.length,
    requisitions: filteredRequisitions.value.length,
    orders: filteredPurchaseOrders.value.length,
    receipts: filteredReceipts.value.length,
    invoices: filteredInvoices.value.length,
    payments: filteredPayments.value.length,
    returns: filteredReturns.value.length,
    grni: filteredGrni.value.length,
}[tab.value]));
const editingSupplierId = ref<number | null>(null);
const profileSupplier = ref<SupplierProfile | null>(null),
    profileLoading = ref(false),
    profileSaving = ref(false);
const contactForm = reactive({
    name: '',
    designation: '',
    email: '',
    phone: '',
    is_primary: false,
    notes: '',
});
const documentCategory = ref('other'),
    documentExpiry = ref('');
const showSupplier = ref(false),
    showOrder = ref(false),
    showReceive = ref(false),
    showInvoice = ref(false),
    showPayment = ref(false),
    showReturn = ref(false),
    showRequisition = ref(false),
    showRevision = ref(false);
const supplierForm = reactive({
    supplier_code: '',
    name: '',
    legal_name: '',
    email: '',
    phone: '',
    tax_number: '',
    contact_person: '',
    address: '',
    city: '',
    country: 'Bangladesh',
    payment_terms: '',
    credit_days: '0',
    status: 'active',
    notes: '',
});
const requisitionForm = reactive({
    location_id: '',
    purpose: '',
    required_by: '',
});
const requisitionItems = ref<
    Array<{
        product_id: number | null;
        product_variant_id: number | null;
        quantity: string;
    }>
>([{ product_id: null, product_variant_id: null, quantity: '1' }]);
const orderForm = reactive({
    supplier_id: '',
    location_id: '',
    purchase_requisition_id: '',
    order_date: new Date().toISOString().slice(0, 10),
    expected_at: '',
    notes: '',
});
const orderItems = ref<
    Array<{
        product_id: number | null;
        product_variant_id: number | null;
        quantity: string;
        unit_cost: string;
        discount_amount: string;
        tax_amount: string;
        description: string;
    }>
>([
    {
        product_id: null,
        product_variant_id: null,
        quantity: '1',
        unit_cost: '0.00',
        discount_amount: '0.00',
        tax_amount: '0.00',
        description: '',
    },
]);
const receiveForm = reactive({
    order_id: '',
    received_date: new Date().toISOString().slice(0, 10),
    delivery_note: '',
    purchase_order_item_id: '',
    received_quantity: '1',
    accepted_quantity: '1',
    rejected_quantity: '0',
    rejection_reason: '',
});
const invoiceForm = reactive({
    order_id: '',
    invoice_number: '',
    invoice_date: new Date().toISOString().slice(0, 10),
    due_date: '',
    purchase_order_item_id: '',
    quantity: '1',
    unit_cost: '0.00',
    tax_total: '0.00',
    discount_total: '0.00',
});
const paymentForm = reactive({
    invoice_id: '',
    payment_date: new Date().toISOString().slice(0, 10),
    amount: '',
    payment_method: 'bank',
    cash_account_id: '',
    reference: '',
});
const returnForm = reactive({
    invoice_id: '',
    reason: '',
    purchase_order_item_id: '',
    quantity: '1',
    return_date: new Date().toISOString().slice(0, 10),
});
const revisionOrder = ref<PurchaseOrder | null>(null);
const revisionForm = reactive({
    reason: '',
    order_date: '',
    expected_at: '',
    notes: '',
});
const revisionItems = ref<RevisionItem[]>([]);

const selectedOrder = computed(
    () =>
        data.value?.purchase_orders.find(
            (x) => String(x.id) === receiveForm.order_id,
        ) ?? null,
);
const selectedReturnInvoice = computed(
    () =>
        data.value?.invoices.find(
            (x) => String(x.id) === returnForm.invoice_id,
        ) ?? null,
);
const selectedReturnOrder = computed(
    () =>
        data.value?.purchase_orders.find(
            (x) => x.id === selectedReturnInvoice.value?.purchase_order_id,
        ) ?? null,
);
const csrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((v) => v.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
const procurementToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 3600,
    timerProgressBar: true,
    heightAuto: false,
    customClass: { popup: 'madina-procurement-toast' },
});
function notify(message: string, icon: 'success' | 'error' | 'warning' | 'info' = 'success'): void {
    void procurementToast.fire({
        icon,
        title: icon === 'success' ? 'Success' : icon === 'warning' ? 'Attention' : icon === 'info' ? 'Information' : 'Action failed',
        text: message,
    });
}
async function confirmProcurement(title: string, text: string, confirmText = 'Confirm'): Promise<boolean> {
    const result = await Swal.fire({
        title, text, icon: 'warning', showCancelButton: true,
        confirmButtonText: confirmText, cancelButtonText: 'Cancel',
        reverseButtons: true, focusCancel: true, heightAuto: false,
        customClass: { popup: 'madina-procurement-dialog', confirmButton: 'madina-procurement-confirm', cancelButton: 'madina-procurement-cancel' },
    });
    return result.isConfirmed;
}
async function askProcurementReason(title: string): Promise<string | null> {
    const result = await Swal.fire({
        title, input: 'textarea', inputLabel: 'Reason', inputPlaceholder: 'Enter a clear reason…',
        inputAttributes: { 'aria-label': 'Reason' },
        inputValidator: value => !String(value ?? '').trim() ? 'A reason is required.' : undefined,
        showCancelButton: true, confirmButtonText: 'Submit reason', cancelButtonText: 'Cancel',
        reverseButtons: true, heightAuto: false,
        customClass: { popup: 'madina-procurement-dialog', confirmButton: 'madina-procurement-confirm', cancelButton: 'madina-procurement-cancel' },
    });
    return result.isConfirmed ? String(result.value).trim() : null;
}
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrf(),
            ...options.headers,
        },
    });
    const payload = await response.json().catch(() => ({}));
    if (!response.ok) {
        const message = payload.errors
            ? Object.values(payload.errors).flat().join(' ')
            : payload.message;
        throw new Error(message || 'Request failed.');
    }
    return payload as T;
}
async function load(): Promise<void> {
    loading.value = true;
    try {
        data.value = await api<Overview>(
            '/api/v1/backend/procurement/overview',
        );
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to load procurement data.', 'error');
    } finally {
        loading.value = false;
    }
}
async function submit(
    url: string,
    body: unknown,
    close: () => void,
    message: string,
    method: 'POST' | 'PUT' = 'POST',
): Promise<void> {
    saving.value = true;
    try {
        await api(url, { method, body: JSON.stringify(body) });
        close();
        notify(message, 'success');
        await load();
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to save procurement record.', 'error');
    } finally {
        saving.value = false;
    }
}
function openSupplier(): void {
    editingSupplierId.value = null;
    Object.assign(supplierForm, {
        supplier_code: '',
        name: '',
        legal_name: '',
        email: '',
        phone: '',
        tax_number: '',
        contact_person: '',
        address: '',
        city: '',
        country: 'Bangladesh',
        payment_terms: '',
        credit_days: '0',
        status: 'active',
        notes: '',
    });
    showSupplier.value = true;
}
function editSupplier(supplier: Supplier): void {
    editingSupplierId.value = supplier.id;
    Object.assign(supplierForm, {
        supplier_code: supplier.supplier_code,
        name: supplier.name,
        legal_name: supplier.legal_name ?? '',
        email: supplier.email ?? '',
        phone: supplier.phone ?? '',
        tax_number: supplier.tax_number ?? '',
        contact_person: supplier.contact_person ?? '',
        address: supplier.address ?? '',
        city: supplier.city ?? '',
        country: supplier.country ?? 'Bangladesh',
        payment_terms: supplier.payment_terms ?? '',
        credit_days: String(supplier.credit_days ?? 0),
        status: supplier.status,
        notes: supplier.notes ?? '',
    });
    showSupplier.value = true;
}
function saveSupplier(): void {
    const body = {
        ...supplierForm,
        credit_days: Number(supplierForm.credit_days),
    };
    void submit(
        editingSupplierId.value
            ? `/api/v1/backend/procurement/suppliers/${editingSupplierId.value}`
            : '/api/v1/backend/procurement/suppliers',
        body,
        () => (showSupplier.value = false),
        editingSupplierId.value ? 'Supplier updated.' : 'Supplier created.',
        editingSupplierId.value ? 'PUT' : 'POST',
    );
}
function addRequisitionItem(): void {
    requisitionItems.value.push({
        product_id: null,
        product_variant_id: null,
        quantity: '1',
    });
}
function removeRequisitionItem(index: number): void {
    if (requisitionItems.value.length > 1)
        requisitionItems.value.splice(index, 1);
}
function openRequisition(): void {
    Object.assign(requisitionForm, {
        location_id: '',
        purpose: '',
        required_by: '',
    });
    requisitionItems.value = [{ product_id: null, product_variant_id: null, quantity: '1' }];
    showRequisition.value = true;
}
function saveRequisition(): void {
    if (
        !requisitionForm.location_id ||
        requisitionItems.value.some(
            (item) =>
                (!item.product_id && !item.product_variant_id) ||
                Number(item.quantity) <= 0,
        )
    ) {
        notify('Select a location and a valid product/variant and quantity for every line.', 'warning');
        return;
    }
    void submit(
        '/api/v1/backend/procurement/requisitions',
        {
            location_id: Number(requisitionForm.location_id),
            purpose: requisitionForm.purpose,
            required_by: requisitionForm.required_by || null,
            items: requisitionItems.value.map((item) => ({ ...item })),
        },
        () => (showRequisition.value = false),
        'Purchase requisition created.',
    );
}
function addOrderItem(): void {
    orderItems.value.push({
        product_id: null,
        product_variant_id: null,
        quantity: '1',
        unit_cost: '0.00',
        discount_amount: '0.00',
        tax_amount: '0.00',
        description: '',
    });
}
function removeOrderItem(index: number): void {
    if (orderItems.value.length > 1) orderItems.value.splice(index, 1);
}
function loadRequisitionLines(): void {
    const req = data.value?.requisitions.find(
        (item) => String(item.id) === orderForm.purchase_requisition_id,
    );
    if (!req) return;
    orderForm.location_id = String(req.location_id);
    orderItems.value = req.items.map((item) => ({
        product_id: item.product_id,
        product_variant_id: item.product_variant_id,
        quantity: item.quantity,
        unit_cost: '0.00',
        discount_amount: '0.00',
        tax_amount: '0.00',
        description: '',
    }));
}
function openOrder(): void {
    Object.assign(orderForm, {
        supplier_id: '',
        location_id: '',
        purchase_requisition_id: '',
        order_date: new Date().toISOString().slice(0, 10),
        expected_at: '',
        notes: '',
    });
    orderItems.value = [{
        product_id: null,
        product_variant_id: null,
        quantity: '1',
        unit_cost: '0.00',
        discount_amount: '0.00',
        tax_amount: '0.00',
        description: '',
    }];
    showOrder.value = true;
}
function saveOrder(): void {
    if (
        !orderForm.supplier_id ||
        !orderForm.location_id ||
        orderItems.value.some(
            (item) =>
                (!item.product_id && !item.product_variant_id) ||
                Number(item.quantity) <= 0 ||
                Number(item.unit_cost) <= 0 ||
                Number(item.discount_amount) < 0 ||
                Number(item.tax_amount) < 0,
        )
    ) {
        notify('Select supplier, location and valid product, quantity, unit cost, discount and tax for every line.', 'warning');
        return;
    }
    void submit(
        '/api/v1/backend/procurement/orders',
        {
            supplier_id: Number(orderForm.supplier_id),
            location_id: Number(orderForm.location_id),
            purchase_requisition_id: orderForm.purchase_requisition_id
                ? Number(orderForm.purchase_requisition_id)
                : null,
            order_date: orderForm.order_date,
            expected_at: orderForm.expected_at || null,
            notes: orderForm.notes,
            items: orderItems.value.map((item) => ({ ...item })),
        },
        () => (showOrder.value = false),
        'Purchase order created as draft.',
    );
}
function openReceive(po: PurchaseOrder): void {
    receiveForm.order_id = String(po.id);
    receiveForm.purchase_order_item_id = '';
    receiveForm.received_quantity = '1';
    receiveForm.accepted_quantity = '1';
    receiveForm.rejected_quantity = '0';
    showReceive.value = true;
}
function saveReceipt(): void {
    const po = selectedOrder.value;
    if (!po || !receiveForm.purchase_order_item_id) {
        notify('Select a purchase order item.', 'warning');
        return;
    }
    void submit(
        `/api/v1/backend/procurement/orders/${po.id}/receive`,
        {
            received_date: receiveForm.received_date,
            delivery_note: receiveForm.delivery_note,
            idempotency_key: crypto.randomUUID(),
            items: [
                {
                    purchase_order_item_id: Number(
                        receiveForm.purchase_order_item_id,
                    ),
                    received_quantity: receiveForm.received_quantity,
                    accepted_quantity: receiveForm.accepted_quantity,
                    rejected_quantity: receiveForm.rejected_quantity,
                    rejection_reason: receiveForm.rejection_reason || null,
                },
            ],
        },
        () => (showReceive.value = false),
        'Goods receipt posted and accepted stock received.',
    );
}
function invoiceRemaining(po: PurchaseOrder, item: POItem): number {
    const billed = (data.value?.invoices ?? [])
        .filter((x) => x.purchase_order_id === po.id)
        .flatMap((x) => x.items ?? [])
        .filter((x) => x.purchase_order_item_id === item.id)
        .reduce((sum, x) => sum + Number(x.quantity), 0);
    return Math.max(0, Number(item.accepted_quantity) - billed);
}
function openInvoice(po: PurchaseOrder): void {
    const item = po.items.find((x) => invoiceRemaining(po, x) > 0);
    const qty = item ? invoiceRemaining(po, item) : 0,
        ordered = Number(item?.quantity ?? 0);
    const ratio = ordered > 0 ? qty / ordered : 0;
    invoiceForm.order_id = String(po.id);
    invoiceForm.invoice_number = '';
    invoiceForm.purchase_order_item_id = String(item?.id ?? '');
    invoiceForm.quantity = qty > 0 ? qty.toString() : '1';
    invoiceForm.unit_cost = item?.unit_cost ?? '0.00';
    invoiceForm.tax_total = (Number(item?.tax_amount ?? 0) * ratio).toFixed(2);
    invoiceForm.discount_total = (
        Number(item?.discount_amount ?? 0) * ratio
    ).toFixed(2);
    showInvoice.value = true;
}
function saveInvoice(): void {
    void submit(
        `/api/v1/backend/procurement/orders/${invoiceForm.order_id}/invoices`,
        {
            invoice_number: invoiceForm.invoice_number,
            invoice_date: invoiceForm.invoice_date,
            due_date: invoiceForm.due_date || null,
            items: [
                {
                    purchase_order_item_id: Number(
                        invoiceForm.purchase_order_item_id,
                    ),
                    quantity: invoiceForm.quantity,
                    unit_cost: invoiceForm.unit_cost,
                },
            ],
            tax_total: invoiceForm.tax_total,
            discount_total: invoiceForm.discount_total,
        },
        () => (showInvoice.value = false),
        'Supplier invoice saved as draft.',
    );
}
function postInvoice(invoice: Invoice): void {
    void submit(
        `/api/v1/backend/procurement/invoices/${invoice.id}/post`,
        {},
        () => {},
        'Supplier invoice posted to Accounts Payable.',
    );
}
function openPayment(invoice: Invoice): void {
    paymentForm.invoice_id = String(invoice.id);
    paymentForm.amount = (
        Number(invoice.grand_total) - Number(invoice.paid_total)
    ).toFixed(2);
    paymentForm.cash_account_id = String(
        data.value?.cash_accounts[0]?.id ?? '',
    );
    showPayment.value = true;
}
function returnRemaining(invoice: Invoice, itemId: number): number {
    const billed = Number(
        invoice.items?.find((x) => x.purchase_order_item_id === itemId)
            ?.quantity ?? 0,
    );
    const returned = (data.value?.returns ?? [])
        .filter((x) => x.supplier_invoice_id === invoice.id)
        .flatMap((x) => x.items ?? [])
        .filter((x) => x.purchase_order_item_id === itemId)
        .reduce((sum, x) => sum + Number(x.quantity), 0);
    return Math.max(0, billed - returned);
}
function openReturn(invoice: Invoice): void {
    const item = invoice.items?.find(
        (x) => returnRemaining(invoice, x.purchase_order_item_id) > 0,
    );
    returnForm.invoice_id = String(invoice.id);
    returnForm.reason = '';
    returnForm.purchase_order_item_id = String(
        item?.purchase_order_item_id ?? '',
    );
    returnForm.quantity = item
        ? String(returnRemaining(invoice, item.purchase_order_item_id))
        : '1';
    showReturn.value = true;
}
function saveReturn(): void {
    if (!returnForm.purchase_order_item_id) {
        notify('Select a purchase order item.', 'warning');
        return;
    }
    void submit(
        `/api/v1/backend/procurement/invoices/${returnForm.invoice_id}/returns`,
        {
            return_date: returnForm.return_date,
            reason: returnForm.reason,
            idempotency_key: crypto.randomUUID(),
            items: [
                {
                    purchase_order_item_id: Number(
                        returnForm.purchase_order_item_id,
                    ),
                    quantity: returnForm.quantity,
                },
            ],
        },
        () => (showReturn.value = false),
        'Supplier return posted and inventory/accounting adjusted.',
    );
}
function savePayment(): void {
    void submit(
        `/api/v1/backend/procurement/invoices/${paymentForm.invoice_id}/payments`,
        {
            payment_date: paymentForm.payment_date,
            amount: paymentForm.amount,
            payment_method: paymentForm.payment_method,
            cash_account_id: Number(paymentForm.cash_account_id),
            reference: paymentForm.reference || null,
            idempotency_key: crypto.randomUUID(),
        },
        () => (showPayment.value = false),
        'Supplier payment posted.',
    );
}
function openRevision(po: PurchaseOrder): void {
    revisionOrder.value = po;
    Object.assign(revisionForm, {
        reason: '',
        order_date: po.order_date ?? new Date().toISOString().slice(0, 10),
        expected_at: po.expected_at ?? '',
        notes: po.notes ?? '',
    });
    revisionItems.value = po.items.map((item) => ({
        product_id: item.product_id,
        product_variant_id: item.product_variant_id,
        description: item.description ?? null,
        quantity: item.quantity,
        unit_cost: item.unit_cost,
        discount_amount: item.discount_amount,
        tax_amount: item.tax_amount,
    }));
    showRevision.value = true;
}
function addRevisionItem(): void {
    revisionItems.value.push({
        product_id: null,
        product_variant_id: null,
        description: '',
        quantity: '1',
        unit_cost: '0.00',
        discount_amount: '0.00',
        tax_amount: '0.00',
    });
}
function removeRevisionItem(index: number): void {
    if (revisionItems.value.length > 1) revisionItems.value.splice(index, 1);
}
function saveRevision(): void {
    const po = revisionOrder.value;
    if (!po || revisionItems.value.length === 0) {
        notify('A revision must contain at least one item.', 'warning');
        return;
    }
    if (
        revisionItems.value.some(
            (item) => !item.product_id && !item.product_variant_id,
        )
    ) {
        notify('Each revision line must select a product or variant.', 'warning');
        return;
    }
    void submit(
        `/api/v1/backend/procurement/orders/${po.id}/revisions`,
        {
            reason: revisionForm.reason,
            order_date: revisionForm.order_date,
            expected_at: revisionForm.expected_at || null,
            notes: revisionForm.notes || null,
            items: revisionItems.value,
        },
        () => {
            showRevision.value = false;
            revisionOrder.value = null;
        },
        'Purchase order revision submitted for independent approval.',
    );
}
function approveRevision(revision: PurchaseOrderRevision): void {
    void submit(
        `/api/v1/backend/procurement/order-revisions/${revision.id}/approve`,
        {},
        () => {},
        `Revision #${revision.revision_number} approved and applied.`,
    );
}
async function rejectRevision(revision: PurchaseOrderRevision): Promise<void> {
    const reason = await askProcurementReason(`Reject revision #${revision.revision_number}?`);
    if (reason) void submit(`/api/v1/backend/procurement/order-revisions/${revision.id}/reject`, { reason }, () => {}, `Revision #${revision.revision_number} rejected.`);
}

function submitRequisition(row: Requisition): void {
    void submit(
        `/api/v1/backend/procurement/requisitions/${row.id}/submit`,
        {},
        () => {},
        'Requisition submitted for approval.',
    );
}
function approveRequisition(row: Requisition): void {
    void submit(
        `/api/v1/backend/procurement/requisitions/${row.id}/approve`,
        {},
        () => {},
        'Requisition approved.',
    );
}
async function rejectRequisition(row: Requisition): Promise<void> {
    const reason = await askProcurementReason('Reject purchase requisition?');
    if (reason) void submit(`/api/v1/backend/procurement/requisitions/${row.id}/reject`, { reason }, () => {}, 'Requisition rejected.');
}
async function cancelRequisition(row: Requisition): Promise<void> {
    if (await confirmProcurement('Cancel requisition?', `Cancel ${row.requisition_number}?`, 'Cancel requisition'))
        void submit(`/api/v1/backend/procurement/requisitions/${row.id}/cancel`, {}, () => {}, 'Requisition cancelled.');
}
function submitOrder(row: PurchaseOrder): void {
    void submit(
        `/api/v1/backend/procurement/orders/${row.id}/submit`,
        {},
        () => {},
        'Purchase order submitted for approval.',
    );
}
function approveOrder(row: PurchaseOrder): void {
    void submit(
        `/api/v1/backend/procurement/orders/${row.id}/approve`,
        {},
        () => {},
        'Purchase order approved.',
    );
}
async function rejectOrder(row: PurchaseOrder): Promise<void> {
    const reason = await askProcurementReason('Reject purchase order?');
    if (reason) void submit(`/api/v1/backend/procurement/orders/${row.id}/reject`, { reason }, () => {}, 'Purchase order rejected.');
}
async function cancelOrder(row: PurchaseOrder): Promise<void> {
    if (await confirmProcurement('Cancel purchase order?', `Cancel ${row.po_number}?`, 'Cancel purchase order'))
        void submit(`/api/v1/backend/procurement/orders/${row.id}/cancel`, {}, () => {}, 'Purchase order cancelled.');
}

async function openSupplierProfile(supplier: Supplier): Promise<void> {
    profileSupplier.value = null;
    profileLoading.value = true;
    try {
        const result = await api<{ supplier: SupplierProfile }>(
            `/api/v1/backend/procurement/suppliers/${supplier.id}`,
        );
        profileSupplier.value = result.supplier;
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to load supplier profile.', 'error');
    } finally {
        profileLoading.value = false;
    }
}
async function addSupplierContact(): Promise<void> {
    if (!profileSupplier.value) return;
    profileSaving.value = true;
    try {
        await api(
            `/api/v1/backend/procurement/suppliers/${profileSupplier.value.id}/contacts`,
            { method: 'POST', body: JSON.stringify({ ...contactForm }) },
        );
        Object.assign(contactForm, {
            name: '',
            designation: '',
            email: '',
            phone: '',
            is_primary: false,
            notes: '',
        });
        await openSupplierProfile(profileSupplier.value);
        notify('Supplier contact added.', 'success');
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to add supplier contact.', 'error');
    } finally {
        profileSaving.value = false;
    }
}
async function deleteSupplierContact(contact: SupplierContact): Promise<void> {
    if (
        !profileSupplier.value ||
        !(await confirmProcurement('Delete supplier contact?', `Delete ${contact.name}? This cannot be undone.`, 'Delete contact'))
    )
        return;
    try {
        await api(
            `/api/v1/backend/procurement/suppliers/${profileSupplier.value.id}/contacts/${contact.id}`,
            { method: 'DELETE' },
        );
        await openSupplierProfile(profileSupplier.value);
        notify('Supplier contact deleted.', 'success');
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to delete supplier contact.', 'error');
    }
}
async function uploadSupplierDocument(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement,
        file = input.files?.[0];
    if (!profileSupplier.value || !file) return;
    const form = new FormData();
    form.append('file', file);
    form.append('category', documentCategory.value);
    if (documentExpiry.value) form.append('expires_at', documentExpiry.value);
    profileSaving.value = true;
    try {
        const response = await fetch(
            `/api/v1/backend/procurement/suppliers/${profileSupplier.value.id}/documents`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: form,
            },
        );
        const payload = await response.json().catch(() => ({}));
        if (!response.ok)
            throw new Error(
                payload.errors
                    ? Object.values(payload.errors).flat().join(' ')
                    : payload.message || 'Document upload failed.',
            );
        await openSupplierProfile(profileSupplier.value);
        notify('Supplier document uploaded.', 'success');
        input.value = '';
        documentExpiry.value = '';
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to upload supplier document.', 'error');
    } finally {
        profileSaving.value = false;
    }
}
async function deleteSupplierDocument(
    document: SupplierDocument,
): Promise<void> {
    if (
        !profileSupplier.value ||
        !(await confirmProcurement('Delete supplier document?', `Delete ${document.original_name}? This cannot be undone.`, 'Delete document'))
    )
        return;
    try {
        await api(
            `/api/v1/backend/procurement/suppliers/${profileSupplier.value.id}/documents/${document.id}`,
            { method: 'DELETE' },
        );
        await openSupplierProfile(profileSupplier.value);
        notify('Supplier document deleted.', 'success');
    } catch (e) {
        notify(e instanceof Error ? e.message : 'Unable to delete supplier document.', 'error');
    }
}
function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(1)} MB`;
}
function supplierBalance(id: number): string {
    return (
        data.value?.supplier_balances.find((x) => x.supplier_id === id)
            ?.balance ?? '0'
    );
}
function itemLabel(item: POItem): string {
    return (
        item.description ||
        item.product?.name ||
        item.variant?.product?.name ||
        `Item #${item.id}`
    );
}
function money(v: string | number, currency = 'BDT'): string {
    try {
        return new Intl.NumberFormat('en-BD', {
            style: 'currency',
            currency,
            maximumFractionDigits: 2,
        }).format(Number(v || 0));
    } catch {
        return `${currency} ${Number(v || 0).toFixed(2)}`;
    }
}
function closeAll(): void {
    showSupplier.value =
        showOrder.value =
        showReceive.value =
        showInvoice.value =
        showPayment.value =
        showReturn.value =
        showRequisition.value =
        showRevision.value =
            false;
}
function handleProcurementModalKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Escape' || saving.value || profileSaving.value) return;
    if (recordPreview.value) recordPreview.value = null;
    else if (profileSupplier.value || profileLoading.value) profileSupplier.value = null;
    else closeAll();
}
onMounted(() => {
    load();
    window.addEventListener('keydown', handleProcurementModalKeydown);
});
onBeforeUnmount(() => window.removeEventListener('keydown', handleProcurementModalKeydown));
</script>

<template>
    <Head title="Procurement & Suppliers" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <section class="orders-page procurement-page order-master-page">
            <header class="orders-hero procurement-hero">
                <div>
                    <div class="orders-breadcrumb">
                        <a href="/backend/dashboard">Operations</a>
                        <Icon name="chevron-right" :size="13" />
                        <strong>Supply Chain</strong>
                    </div>
                    <div class="orders-title">
                        <span class="orders-title-icon procurement-title-icon"><Icon name="shopping-bag" :size="24" /></span>
                        <div>
                            <h1>Procurement &amp; Suppliers</h1>
                            <p>Manage supplier records, purchasing, receiving and accounts payable.</p>
                        </div>
                    </div>
                </div>
                <div class="procurement-hero-actions" aria-label="Procurement quick actions">
                    <button type="button" class="procurement-create-action procurement-create-secondary" @click="openSupplier">
                        <Icon name="user-plus" :size="16" />
                        <span>New Supplier</span>
                    </button>
                    <button type="button" class="procurement-create-action procurement-create-secondary" @click="openRequisition">
                        <Icon name="clipboard-list" :size="16" />
                        <span>Create Requisition</span>
                    </button>
                    <button type="button" class="procurement-create-action procurement-create-primary" @click="openOrder">
                        <Icon name="file-plus" :size="16" />
                        <span>Create Purchase Order</span>
                    </button>
                </div>
            </header>
            <section class="orders-metrics procurement-metrics" aria-label="Procurement overview">
                <article class="orders-metric-card metric-total">
                    <div class="metric-card-top"><span class="metric-label">Active suppliers</span></div>
                    <strong>{{ data?.summary.active_suppliers ?? 0 }}</strong><span class="metric-foot">Approved supplier records</span>
                </article>
                <article class="orders-metric-card metric-active">
                    <div class="metric-card-top"><span class="metric-label">Open purchase orders</span></div>
                    <strong>{{ data?.summary.open_purchase_orders ?? 0 }}</strong><span class="metric-foot">Orders in progress</span>
                </article>
                <article class="orders-metric-card metric-pending">
                    <div class="metric-card-top"><span class="metric-label">Invoices awaiting payment</span></div>
                    <strong>{{ data?.summary.unpaid_invoices ?? 0 }}</strong><span class="metric-foot">Supplier invoices outstanding</span>
                </article>
                <article class="orders-metric-card metric-fulfilled">
                    <div class="metric-card-top"><span class="metric-label">Outstanding payable</span></div>
                    <strong>{{ money(data?.summary.outstanding_payable ?? '0') }}</strong><span class="metric-foot">Total supplier balance due</span>
                </article>
            </section>
            <section class="orders-panel procurement-panel">
                <div class="orders-panel-head">
                    <div class="procurement-register-heading">
                        <span class="procurement-section-eyebrow">SUPPLY CHAIN WORKSPACE</span>
                        <h2>Procurement register</h2>
                        <p>Search, review and manage supplier and purchasing records from one workspace.</p>
                    </div>
                    <div class="procurement-panel-head-actions">
                        <span class="orders-count">{{ matchingRecordCount }} matching records</span>
                        <a
                            v-if="tab === 'suppliers'"
                            href="/api/v1/backend/procurement/suppliers/export"
                            class="orders-secondary procurement-export"
                        >Export CSV</a>
                    </div>
                </div>
            <div class="orders-toolbar procurement-toolbar">
                <label class="orders-search procurement-search">
                    <Icon name="search" :size="18" />
                    <input v-model="registerSearch" type="search" placeholder="Search suppliers, purchase orders, invoices…" />
                </label>
                <label class="orders-filter">
                    <span>Status</span>
                    <select v-model="registerStatus">
                        <option value="all">All statuses</option>
                        <option value="active">Active</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="draft">Draft</option>
                        <option value="ordered">Ordered</option>
                        <option value="partially_received">Partially received</option>
                        <option value="received">Received</option>
                        <option value="paid">Paid</option>
                        <option value="cancelled">Cancelled</option>
                        <option value="matched">Matched</option>
                        <option value="unbilled">Unbilled</option>
                        <option value="over_invoiced">Over invoiced</option>
                    </select>
                </label>
            </div>
            <nav class="procurement-tabs" aria-label="Procurement sections" role="tablist">
                <button
                    v-for="item in [
                        { id: 'suppliers', label: 'Suppliers' },
                        { id: 'requisitions', label: 'Requisitions' },
                        { id: 'orders', label: 'Purchase Orders' },
                        { id: 'receipts', label: 'Goods Receipts' },
                        { id: 'invoices', label: 'Supplier Invoices' },
                        { id: 'payments', label: 'Payments' },
                        { id: 'returns', label: 'Returns' },
                        { id: 'grni', label: 'GRNI Reconciliation' },
                    ]"
                    :key="item.id"
                    class="procurement-tab"
                    type="button"
                    role="tab"
                    :aria-selected="tab === item.id"
                    :class="{ active: tab === item.id }"
                    @click="
                        tab = item.id as
                            | 'suppliers'
                            | 'requisitions'
                            | 'orders'
                            | 'receipts'
                            | 'invoices'
                            | 'payments'
                            | 'returns'
                            | 'grni'
                    "
                >
                    {{ item.label }}
                </button>
            </nav>
            
            <div
                v-if="loading"
                class="py-12 text-center text-sm text-slate-500"
            >
                Loading procurement records…
            </div>
            <div
                v-else
                class="orders-table-wrap procurement-table-wrap"
            >
                <table
                    v-if="tab === 'suppliers'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">Supplier</th>
                            <th class="p-3">Contact</th>
                            <th class="p-3">Credit terms</th>
                            <th class="p-3">Orders</th>
                            <th class="p-3">Payable balance</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="s in filteredSuppliers"
                            :key="s.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3">
                                <b>{{ s.name }}</b>
                                <p class="text-xs text-slate-500">
                                    {{ s.supplier_code }}
                                </p>
                            </td>
                            <td class="p-3">
                                {{ s.contact_person || '—' }}
                                <p class="text-xs text-slate-500">
                                    {{ s.email || s.phone || '—' }}
                                </p>
                            </td>
                            <td class="p-3">{{ s.credit_days }} days</td>
                            <td class="p-3">
                                {{ s.purchase_orders_count ?? 0 }}
                            </td>
                            <td class="p-3">
                                {{ money(supplierBalance(s.id)) }}
                            </td>
                            <td class="p-3"><span class="procurement-status-badge" :data-status="s.status">{{ s.status.replaceAll('_', ' ') }}</span></td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button
                                        type="button"
                                        title="View supplier profile"
                                        aria-label="View supplier profile"
                                        @click="openSupplierProfile(s)"
                                    >
                                        <Icon name="eye" :size="16" />
                                    </button>
                                    <button
                                        type="button"
                                        title="Edit supplier"
                                        aria-label="Edit supplier"
                                        @click="editSupplier(s)"
                                    >
                                        <Icon name="pencil" :size="16" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table
                    v-else-if="tab === 'requisitions'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">Requisition</th>
                            <th class="p-3">Location</th>
                            <th class="p-3">Required by</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="r in filteredRequisitions"
                            :key="r.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">
                                {{ r.requisition_number }}
                            </td>
                            <td class="p-3">{{ r.location?.name ?? '—' }}</td>
                            <td class="p-3">{{ r.required_by ?? '—' }}</td>
                            <td class="p-3"><span class="procurement-status-badge" :data-status="r.status">{{ r.status.replaceAll('_', ' ') }}</span></td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button
                                        v-if="
                                            ['draft', 'rejected'].includes(
                                                r.status,
                                            )
                                        "
                                        class="text-[var(--ms-primary)]"
                                        @click="submitRequisition(r)"
                                        type="button"
                                        title="Submit requisition"
                                        aria-label="Submit requisition"
                                    >
                                        <Icon name="list-check" :size="16" />
                                    </button
                                    ><button
                                        v-if="
                                            ['draft', 'submitted'].includes(
                                                r.status,
                                            )
                                        "
                                        type="button"
                                        title="Approve requisition"
                                        aria-label="Approve requisition"
                                        @click="approveRequisition(r)"
                                    >
                                        <Icon name="check" :size="16" />
                                    </button
                                    ><button
                                        v-if="
                                            ['draft', 'submitted'].includes(
                                                r.status,
                                            )
                                        "
                                        type="button"
                                        title="Reject requisition"
                                        aria-label="Reject requisition"
                                        @click="rejectRequisition(r)"
                                    >
                                        <Icon name="clipboard-x" :size="16" />
                                    </button
                                    ><button
                                        v-if="
                                            ['draft', 'rejected'].includes(
                                                r.status,
                                            )
                                        "
                                        type="button"
                                        title="Cancel requisition"
                                        aria-label="Cancel requisition"
                                        @click="cancelRequisition(r)"
                                    >
                                        <Icon name="x" :size="16" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table
                    v-else-if="tab === 'orders'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">PO</th>
                            <th class="p-3">Supplier</th>
                            <th class="p-3">Location</th>
                            <th class="p-3">Total</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="po in filteredPurchaseOrders"
                            :key="po.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">
                                {{ po.po_number }}
                                <p class="text-xs font-normal text-slate-500">
                                    Revision {{ po.revision_no ?? 1 }}
                                </p>
                            </td>
                            <td class="p-3">{{ po.supplier?.name ?? '—' }}</td>
                            <td class="p-3">{{ po.location?.name ?? '—' }}</td>
                            <td class="p-3">{{ money(po.grand_total) }}</td>
                            <td class="p-3"><span class="procurement-status-badge" :data-status="po.status">{{ po.status.replaceAll('_', ' ') }}</span></td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button
                                        v-if="
                                            ['draft', 'rejected'].includes(
                                                po.status,
                                            )
                                        "
                                        type="button"
                                        title="Submit purchase order"
                                        aria-label="Submit purchase order"
                                        @click="submitOrder(po)"
                                    >
                                        <Icon name="list-check" :size="16" />
                                    </button
                                    ><button
                                        v-if="
                                            ['draft', 'submitted'].includes(
                                                po.status,
                                            )
                                        "
                                        type="button"
                                        title="Approve purchase order"
                                        aria-label="Approve purchase order"
                                        @click="approveOrder(po)"
                                    >
                                        <Icon name="check" :size="16" />
                                    </button
                                    ><button
                                        v-if="
                                            ['draft', 'submitted'].includes(
                                                po.status,
                                            )
                                        "
                                        type="button"
                                        title="Reject purchase order"
                                        aria-label="Reject purchase order"
                                        @click="rejectOrder(po)"
                                    >
                                        <Icon name="clipboard-x" :size="16" />
                                    </button
                                    ><button
                                        v-if="
                                            ['draft', 'rejected'].includes(
                                                po.status,
                                            )
                                        "
                                        type="button"
                                        title="Cancel purchase order"
                                        aria-label="Cancel purchase order"
                                        @click="cancelOrder(po)"
                                    >
                                        <Icon name="x" :size="16" />
                                    </button
                                    ><button
                                        v-if="po.status === 'approved'"
                                        class="cursor-pointer text-[var(--ms-primary)] hover:underline"
                                        @click="openRevision(po)"
                                    >
                                        Request revision</button
                                    ><button
                                        v-if="
                                            [
                                                'approved',
                                                'partially_received',
                                            ].includes(po.status)
                                        "
                                        class="cursor-pointer text-[var(--ms-primary)] hover:underline"
                                        @click="openReceive(po)"
                                    >
                                        Receive</button
                                    ><button
                                        v-if="
                                            [
                                                'partially_received',
                                                'received',
                                            ].includes(po.status)
                                        "
                                        class="cursor-pointer text-[var(--ms-primary)] hover:underline"
                                        @click="openInvoice(po)"
                                    >
                                        Add invoice
                                    </button>
                                </div>
                                <div
                                    v-if="(po.revisions ?? []).length"
                                    class="mt-2 space-y-2"
                                >
                                    <details
                                        v-for="revision in po.revisions"
                                        :key="revision.id"
                                        class="rounded-lg bg-slate-50 p-2 text-xs dark:bg-slate-800"
                                    >
                                        <summary
                                            class="cursor-pointer font-medium"
                                        >
                                            Revision #{{
                                                revision.revision_number
                                            }}
                                            · {{ revision.status }} ·
                                            {{
                                                revision.creator?.name ??
                                                'Unknown requester'
                                            }}
                                        </summary>
                                        <p class="mt-1 text-slate-500">
                                            {{ revision.reason }}
                                        </p>
                                        <p
                                            v-if="revision.rejection_reason"
                                            class="mt-1 text-rose-600"
                                        >
                                            Rejected:
                                            {{ revision.rejection_reason }}
                                        </p>
                                        <p
                                            v-if="revision.reviewer"
                                            class="mt-1 text-slate-500"
                                        >
                                            Reviewed by
                                            {{ revision.reviewer.name }}
                                        </p>
                                        <div
                                            v-if="
                                                revision.status === 'submitted'
                                            "
                                            class="orders-row-actions mt-2"
                                        >
                                            <button
                                                type="button"
                                                title="Approve revision"
                                                aria-label="Approve revision"
                                                @click="
                                                    approveRevision(revision)
                                                "
                                            >
                                                <Icon name="check" :size="16" />
                                            </button><button
                                                type="button"
                                                title="Reject revision"
                                                aria-label="Reject revision"
                                                @click="
                                                    rejectRevision(revision)
                                                "
                                            >
                                                <Icon name="clipboard-x" :size="16" />
                                            </button>
                                        </div>
                                        <p
                                            v-if="
                                                revision.proposed_data?.items
                                                    ?.length
                                            "
                                            class="mt-1 text-slate-500"
                                        >
                                            {{
                                                revision.proposed_data.items
                                                    .length
                                            }}
                                            proposed line(s)
                                        </p>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table
                    v-else-if="tab === 'receipts'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">GRN</th>
                            <th class="p-3">Received date</th>
                            <th class="p-3">Status</th>
                            <th class="p-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="r in filteredReceipts"
                            :key="r.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">{{ r.grn_number }}</td>
                            <td class="p-3">{{ r.received_date }}</td>
                            <td class="p-3"><span class="procurement-status-badge" :data-status="r.status">{{ r.status.replaceAll('_', ' ') }}</span></td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button type="button" aria-label="View goods receipt" title="View details" @click="previewRecord(`Goods receipt ${r.grn_number}`, r)"><Icon name="eye" :size="15" /></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table
                    v-else-if="tab === 'invoices'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">Invoice</th>
                            <th class="p-3">Supplier</th>
                            <th class="p-3">Total</th>
                            <th class="p-3">Paid</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="inv in filteredInvoices"
                            :key="inv.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">
                                {{ inv.invoice_number }}
                            </td>
                            <td class="p-3">{{ inv.supplier?.name ?? '—' }}</td>
                            <td class="p-3">{{ money(inv.grand_total) }}</td>
                            <td class="p-3">{{ money(inv.paid_total) }}</td>
                            <td class="p-3"><span class="procurement-status-badge" :data-status="inv.status">{{ inv.status.replaceAll('_', ' ') }}</span></td>
                            <td class="p-3">
                                <div class="flex gap-2">
                                    <button
                                        v-if="inv.status === 'draft'"
                                        class="text-[var(--ms-primary)]"
                                        @click="postInvoice(inv)"
                                    >
                                        Post</button
                                    ><button
                                        v-if="
                                            [
                                                'posted',
                                                'partially_paid',
                                            ].includes(inv.status)
                                        "
                                        class="text-[var(--ms-primary)]"
                                        @click="openPayment(inv)"
                                    >
                                        Pay</button
                                    ><button
                                        v-if="
                                            [
                                                'posted',
                                                'partially_paid',
                                                'paid',
                                            ].includes(inv.status)
                                        "
                                        class="text-[var(--ms-danger)]"
                                        @click="openReturn(inv)"
                                    >
                                        Return goods
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table
                    v-else-if="tab === 'payments'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">Payment</th>
                            <th class="p-3">Date</th>
                            <th class="p-3">Invoice</th>
                            <th class="p-3">Amount</th>
                            <th class="p-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="p in filteredPayments"
                            :key="p.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">
                                {{ p.payment_number }}
                            </td>
                            <td class="p-3">{{ p.payment_date }}</td>
                            <td class="p-3">
                                {{ p.supplier_invoice?.invoice_number ?? '—' }}
                            </td>
                            <td class="p-3">{{ money(p.amount) }}</td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button type="button" aria-label="View payment" title="View details" @click="previewRecord(`Payment ${p.payment_number}`, p)"><Icon name="eye" :size="15" /></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table
                    v-else-if="tab === 'grni'"
                    class="orders-table procurement-table"
                >
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">Purchase order</th>
                            <th class="p-3">Supplier</th>
                            <th class="p-3">Location</th>
                            <th class="p-3 text-right">GRN value</th>
                            <th class="p-3 text-right">Invoiced value</th>
                            <th class="p-3 text-right">Outstanding GRNI</th>
                            <th class="p-3">Reconciliation</th>
                            <th class="p-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in filteredGrni"
                            :key="row.purchase_order_id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">{{ row.po_number }}</td>
                            <td class="p-3">{{ row.supplier_name }}</td>
                            <td class="p-3">{{ row.location_name }}</td>
                            <td class="p-3 text-right">
                                {{ money(row.received_value, row.currency) }}
                            </td>
                            <td class="p-3 text-right">
                                {{ money(row.invoiced_value, row.currency) }}
                            </td>
                            <td class="p-3 text-right font-semibold">
                                {{ money(row.outstanding_value, row.currency) }}
                            </td>
                            <td class="p-3">
                                <span
                                    class="procurement-status-badge"
                                    :data-status="row.status"
                                    :class="
                                        row.status === 'matched'
                                            ? 'bg-emerald-100 text-emerald-800'
                                            : row.status === 'unbilled'
                                              ? 'bg-amber-100 text-amber-800'
                                              : 'bg-rose-100 text-rose-800'
                                    "
                                    >{{ row.status.replaceAll('_', ' ') }}</span
                                >
                            </td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button type="button" aria-label="View GRNI reconciliation" title="View details" @click="previewRecord(`GRNI ${row.po_number}`, row)"><Icon name="eye" :size="15" /></button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!data?.grni_reconciliation.length">
                            <td
                                colspan="8"
                                class="p-8 text-center text-slate-500"
                            >
                                No posted GRNI balances for your assigned
                                locations.
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table v-else class="orders-table procurement-table">
                    <thead
                        class="bg-slate-50 text-xs text-slate-500 uppercase dark:bg-slate-800"
                    >
                        <tr>
                            <th class="p-3">Return</th>
                            <th class="p-3">Date</th>
                            <th class="p-3">Total</th>
                            <th class="p-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="r in filteredReturns"
                            :key="r.id"
                            class="border-t dark:border-slate-800"
                        >
                            <td class="p-3 font-medium">
                                {{ r.return_number }}
                            </td>
                            <td class="p-3">{{ r.return_date }}</td>
                            <td class="p-3">{{ money(r.total_amount) }}</td>
                            <td class="p-3">
                                <div class="orders-row-actions">
                                    <button type="button" aria-label="View supplier return" title="View details" @click="previewRecord(`Return ${r.return_number}`, r)"><Icon name="eye" :size="15" /></button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div
                    v-if="
                        !loading &&
                        tab === 'suppliers' &&
                        !data?.suppliers.length
                    "
                    class="p-8 text-center text-sm text-slate-500"
                >
                    No suppliers found.
                </div>
            </div>
            </section>
            <Teleport to="body">
            <div
                v-if="
                    showSupplier ||
                    showRequisition ||
                    showOrder ||
                    showReceive ||
                    showInvoice ||
                    showPayment ||
                    showReturn ||
                    showRevision
                "
                class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 procurement-modal-backdrop" role="presentation"
                @click.self="closeAll"
            >
                <div
                    class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl bg-white p-5 shadow-xl dark:bg-slate-900 procurement-dialog"
                    role="dialog"
                    aria-modal="true"
                >
                    <div class="mb-4 flex items-center justify-between procurement-dialog-head">
                        <h2 class="text-lg font-semibold">
                            {{
                                showSupplier
                                    ? editingSupplierId
                                        ? 'Edit supplier'
                                        : 'Add supplier'
                                    : showRequisition
                                      ? 'New purchase requisition'
                                      : showOrder
                                        ? 'Create purchase order'
                                        : showReceive
                                          ? 'Receive goods'
                                          : showInvoice
                                            ? 'Record supplier invoice'
                                            : showReturn
                                              ? 'Return goods to supplier'
                                              : showRevision
                                                ? 'Revise purchase order'
                                                : 'Record supplier payment'
                            }}
                        </h2>
                        <button
                            class="procurement-close"
                            type="button"
                            aria-label="Close procurement dialog"
                            @click="closeAll"
                        >
                            ✕
                        </button>
                    </div>
                    <form
                        v-if="showSupplier"
                        class="grid gap-3 sm:grid-cols-2"
                        @submit.prevent="saveSupplier"
                    >
                        <label class="text-sm"
                            >Supplier name<input
                                v-model="supplierForm.name"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Supplier code<input
                                v-model="supplierForm.supplier_code"
                                :disabled="!!editingSupplierId"
                                class="mt-1 w-full rounded-lg border p-2 disabled:opacity-60 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Legal name<input
                                v-model="supplierForm.legal_name"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Email<input
                                v-model="supplierForm.email"
                                type="email"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Phone<input
                                v-model="supplierForm.phone"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Contact person<input
                                v-model="supplierForm.contact_person"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Tax number<input
                                v-model="supplierForm.tax_number"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Credit days<input
                                v-model="supplierForm.credit_days"
                                type="number"
                                min="0"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Payment terms<input
                                v-model="supplierForm.payment_terms"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >City<input
                                v-model="supplierForm.city"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Country<input
                                v-model="supplierForm.country"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label v-if="editingSupplierId" class="text-sm"
                            >Status<select
                                v-model="supplierForm.status"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            >
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="blocked">Blocked</option>
                            </select></label
                        ><label class="text-sm sm:col-span-2"
                            >Address<textarea
                                v-model="supplierForm.address"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            ></textarea></label
                        ><label class="text-sm sm:col-span-2"
                            >Notes<textarea
                                v-model="supplierForm.notes"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            ></textarea>
                        </label>
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                :disabled="saving"
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white disabled:opacity-50"
                            >
                                {{
                                    editingSupplierId
                                        ? 'Update supplier'
                                        : 'Save supplier'
                                }}
                            </button>
                        </div>
                    </form>
                    <form
                        v-else-if="showRequisition"
                        class="grid gap-3"
                        @submit.prevent="saveRequisition"
                    >
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="text-sm"
                                >Location<select
                                    v-model="requisitionForm.location_id"
                                    required
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                >
                                    <option value="">Select</option>
                                    <option
                                        v-for="l in data?.locations.filter(
                                            (x) => x.access_level === 'manage',
                                        ) ?? []"
                                        :key="l.id"
                                        :value="String(l.id)"
                                    >
                                        {{ l.name }}
                                    </option>
                                </select></label
                            ><label class="text-sm"
                                >Required by<input
                                    v-model="requisitionForm.required_by"
                                    type="date"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm sm:col-span-2"
                                >Purpose<input
                                    v-model="requisitionForm.purpose"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            /></label>
                        </div>
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold">Requested items</h3>
                            <button
                                type="button"
                                class="rounded-lg border px-3 py-1.5 text-sm"
                                @click="addRequisitionItem"
                            >
                                Add line
                            </button>
                        </div>
                        <div
                            v-for="(item, index) in requisitionItems"
                            :key="index"
                            class="grid gap-2 rounded-xl border p-3 sm:grid-cols-2 dark:border-slate-700"
                        >
                            <div
                                class="flex items-center justify-between sm:col-span-2"
                            >
                                <span
                                    class="text-xs font-semibold text-slate-500"
                                    >Line {{ index + 1 }}</span
                                ><button
                                    type="button"
                                    class="text-xs text-rose-600 disabled:opacity-40"
                                    :disabled="requisitionItems.length === 1"
                                    @click="removeRequisitionItem(index)"
                                >
                                    Remove
                                </button>
                            </div>
                            <label class="text-sm"
                                >Product<select
                                    v-model="item.product_id"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                    @change="item.product_variant_id = null"
                                >
                                    <option :value="null">
                                        Choose product
                                    </option>
                                    <option
                                        v-for="product in data?.products ?? []"
                                        :key="product.id"
                                        :value="product.id"
                                    >
                                        {{ product.name }} ({{ product.sku }})
                                    </option>
                                </select></label
                            ><label class="text-sm"
                                >Variant<select
                                    v-model="item.product_variant_id"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                    @change="item.product_id = null"
                                >
                                    <option :value="null">
                                        Choose variant
                                    </option>
                                    <option
                                        v-for="variant in data?.variants ?? []"
                                        :key="variant.id"
                                        :value="variant.id"
                                    >
                                        {{ variant.product?.name }} —
                                        {{ variant.name }} ({{ variant.sku }})
                                    </option>
                                </select></label
                            ><label class="text-sm"
                                >Quantity<input
                                    v-model="item.quantity"
                                    type="number"
                                    min="0.0001"
                                    step="0.0001"
                                    required
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            /></label>
                        </div>
                        <div class="flex justify-end">
                            <button
                                :disabled="saving"
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white disabled:opacity-50"
                            >
                                Create requisition
                            </button>
                        </div>
                    </form>
                    <form
                        v-else-if="showOrder"
                        class="grid gap-3"
                        @submit.prevent="saveOrder"
                    >
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="text-sm"
                                >Supplier<select
                                    v-model="orderForm.supplier_id"
                                    required
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                >
                                    <option value="">Select</option>
                                    <option
                                        v-for="supplier in data?.suppliers.filter(
                                            (x) => x.status === 'active',
                                        ) ?? []"
                                        :key="supplier.id"
                                        :value="String(supplier.id)"
                                    >
                                        {{ supplier.name }}
                                    </option>
                                </select></label
                            ><label class="text-sm"
                                >Location<select
                                    v-model="orderForm.location_id"
                                    required
                                    :disabled="
                                        !!orderForm.purchase_requisition_id
                                    "
                                    class="mt-1 w-full rounded-lg border p-2 disabled:opacity-60 dark:bg-slate-800"
                                >
                                    <option value="">Select</option>
                                    <option
                                        v-for="location in data?.locations.filter(
                                            (x) => x.access_level === 'manage',
                                        ) ?? []"
                                        :key="location.id"
                                        :value="String(location.id)"
                                    >
                                        {{ location.name }}
                                    </option>
                                </select></label
                            ><label class="text-sm sm:col-span-2"
                                >Approved requisition<select
                                    v-model="orderForm.purchase_requisition_id"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                    @change="loadRequisitionLines"
                                >
                                    <option value="">
                                        Direct purchase (no requisition)
                                    </option>
                                    <option
                                        v-for="req in data?.requisitions.filter(
                                            (x) => x.status === 'approved',
                                        ) ?? []"
                                        :key="req.id"
                                        :value="String(req.id)"
                                    >
                                        {{ req.requisition_number }} —
                                        {{ req.location?.name }}
                                    </option></select
                                ><span class="text-xs text-slate-500"
                                    >Selecting an approved requisition loads
                                    every requested line and quantity. Enter
                                    unit cost for each line; the backend
                                    verifies exact coverage and prevents
                                    duplicate conversion.</span
                                ></label
                            ><label class="text-sm"
                                >Order date<input
                                    v-model="orderForm.order_date"
                                    type="date"
                                    required
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm"
                                >Expected date<input
                                    v-model="orderForm.expected_at"
                                    type="date"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm sm:col-span-2"
                                >Notes<textarea
                                    v-model="orderForm.notes"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                ></textarea>
                            </label>
                        </div>
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold">Purchase order lines</h3>
                            <button
                                type="button"
                                class="rounded-lg border px-3 py-1.5 text-sm"
                                @click="addOrderItem"
                                :disabled="!!orderForm.purchase_requisition_id"
                            >
                                Add line
                            </button>
                        </div>
                        <div
                            v-for="(item, index) in orderItems"
                            :key="index"
                            class="grid gap-2 rounded-xl border p-3 sm:grid-cols-2 dark:border-slate-700"
                        >
                            <div
                                class="flex items-center justify-between sm:col-span-2"
                            >
                                <span
                                    class="text-xs font-semibold text-slate-500"
                                    >Line {{ index + 1 }}</span
                                ><button
                                    type="button"
                                    class="text-xs text-rose-600 disabled:opacity-40"
                                    :disabled="
                                        orderItems.length === 1 ||
                                        !!orderForm.purchase_requisition_id
                                    "
                                    @click="removeOrderItem(index)"
                                >
                                    Remove
                                </button>
                            </div>
                            <label class="text-sm"
                                >Product<select
                                    v-model="item.product_id"
                                    :disabled="
                                        !!orderForm.purchase_requisition_id
                                    "
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                    @change="item.product_variant_id = null"
                                >
                                    <option :value="null">
                                        Choose product
                                    </option>
                                    <option
                                        v-for="product in data?.products ?? []"
                                        :key="product.id"
                                        :value="product.id"
                                    >
                                        {{ product.name }} ({{ product.sku }})
                                    </option>
                                </select></label
                            ><label class="text-sm"
                                >Variant<select
                                    v-model="item.product_variant_id"
                                    :disabled="
                                        !!orderForm.purchase_requisition_id
                                    "
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                    @change="item.product_id = null"
                                >
                                    <option :value="null">
                                        Choose variant
                                    </option>
                                    <option
                                        v-for="variant in data?.variants ?? []"
                                        :key="variant.id"
                                        :value="variant.id"
                                    >
                                        {{ variant.product?.name }} —
                                        {{ variant.name }} ({{ variant.sku }})
                                    </option>
                                </select></label
                            ><label class="text-sm"
                                >Quantity<input
                                    v-model="item.quantity"
                                    type="number"
                                    min="0.0001"
                                    step="0.0001"
                                    required
                                    :readonly="
                                        !!orderForm.purchase_requisition_id
                                    "
                                    class="mt-1 w-full rounded-lg border p-2 read-only:opacity-70 dark:bg-slate-800" /></label
                            ><label class="text-sm"
                                >Unit cost<input
                                    v-model="item.unit_cost"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm"
                                >Discount<input
                                    v-model="item.discount_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm"
                                >Tax<input
                                    v-model="item.tax_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm sm:col-span-2"
                                >Description<input
                                    v-model="item.description"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            /></label>
                        </div>
                        <div class="flex justify-end">
                            <button
                                :disabled="saving"
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white disabled:opacity-50"
                            >
                                Save draft PO
                            </button>
                        </div>
                    </form>
                    <form
                        v-else-if="showRevision"
                        class="grid gap-4"
                        @submit.prevent="saveRevision"
                    >
                        <div
                            class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200"
                        >
                            This submits a proposed revision. The approved
                            purchase order remains unchanged until a different
                            authorized user approves it. Revision is blocked
                            once goods receiving or supplier invoicing has
                            started.
                        </div>
                        <label class="text-sm"
                            >Reason for revision<textarea
                                v-model="revisionForm.reason"
                                required
                                minlength="5"
                                maxlength="2000"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            ></textarea>
                        </label>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <label class="text-sm"
                                >Order date<input
                                    v-model="revisionForm.order_date"
                                    type="date"
                                    required
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                            ><label class="text-sm"
                                >Expected date<input
                                    v-model="revisionForm.expected_at"
                                    type="date"
                                    :min="revisionForm.order_date"
                                    class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            /></label>
                        </div>
                        <label class="text-sm"
                            >Notes<textarea
                                v-model="revisionForm.notes"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            ></textarea>
                        </label>
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold">
                                Proposed purchase order lines
                            </h3>
                            <button
                                type="button"
                                class="rounded-lg border px-3 py-1.5 text-sm"
                                @click="addRevisionItem"
                            >
                                Add line
                            </button>
                        </div>
                        <div
                            v-for="(item, index) in revisionItems"
                            :key="index"
                            class="rounded-xl border p-3 dark:border-slate-700"
                        >
                            <div class="mb-2 flex items-center justify-between">
                                <span
                                    class="text-xs font-semibold text-slate-500"
                                    >Line {{ index + 1 }}</span
                                ><button
                                    type="button"
                                    class="text-xs text-rose-600 disabled:opacity-40"
                                    :disabled="revisionItems.length === 1"
                                    @click="removeRevisionItem(index)"
                                >
                                    Remove
                                </button>
                            </div>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label class="text-sm"
                                    >Product<select
                                        v-model="item.product_id"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                        @change="item.product_variant_id = null"
                                    >
                                        <option :value="null">
                                            Choose product
                                        </option>
                                        <option
                                            v-for="product in data?.products ??
                                            []"
                                            :key="product.id"
                                            :value="product.id"
                                        >
                                            {{ product.name }} ({{
                                                product.sku
                                            }})
                                        </option>
                                    </select></label
                                >
                                <label class="text-sm"
                                    >Variant<select
                                        v-model="item.product_variant_id"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                        @change="item.product_id = null"
                                    >
                                        <option :value="null">
                                            Choose variant
                                        </option>
                                        <option
                                            v-for="variant in data?.variants ??
                                            []"
                                            :key="variant.id"
                                            :value="variant.id"
                                        >
                                            {{ variant.product?.name }} —
                                            {{ variant.name }} ({{
                                                variant.sku
                                            }})
                                        </option>
                                    </select></label
                                >
                                <label class="text-sm"
                                    >Quantity<input
                                        v-model="item.quantity"
                                        required
                                        inputmode="decimal"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                /></label>
                                <label class="text-sm"
                                    >Unit cost<input
                                        v-model="item.unit_cost"
                                        required
                                        inputmode="decimal"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                /></label>
                                <label class="text-sm"
                                    >Discount<input
                                        v-model="item.discount_amount"
                                        inputmode="decimal"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                /></label>
                                <label class="text-sm"
                                    >Tax<input
                                        v-model="item.tax_amount"
                                        inputmode="decimal"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                /></label>
                                <label class="text-sm sm:col-span-2"
                                    >Description<input
                                        v-model="item.description"
                                        class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                                /></label>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button
                                :disabled="saving"
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white disabled:opacity-50"
                            >
                                Submit revision for approval
                            </button>
                        </div>
                    </form>
                    <form
                        v-else-if="showReceive"
                        class="grid gap-3 sm:grid-cols-2"
                        @submit.prevent="saveReceipt"
                    >
                        <label class="text-sm sm:col-span-2"
                            >Purchase order item<select
                                v-model="receiveForm.purchase_order_item_id"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            >
                                <option value="">Select item</option>
                                <option
                                    v-for="i in selectedOrder?.items ?? []"
                                    :key="i.id"
                                    :value="String(i.id)"
                                >
                                    {{ itemLabel(i) }} — ordered
                                    {{ i.quantity }}, physically received
                                    {{ i.received_quantity }}, accepted
                                    {{ i.accepted_quantity }}
                                </option>
                            </select></label
                        ><label class="text-sm"
                            >Received quantity<input
                                v-model="receiveForm.received_quantity"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Accepted quantity<input
                                v-model="receiveForm.accepted_quantity"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Rejected quantity<input
                                v-model="receiveForm.rejected_quantity"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Delivery note<input
                                v-model="receiveForm.delivery_note"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm sm:col-span-2"
                            >Rejection reason<input
                                v-model="receiveForm.rejection_reason"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        /></label>
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white"
                            >
                                Post GRN
                            </button>
                        </div>
                    </form>
                    <form
                        v-else-if="showInvoice"
                        class="grid gap-3 sm:grid-cols-2"
                        @submit.prevent="saveInvoice"
                    >
                        <label class="text-sm"
                            >Supplier invoice number<input
                                v-model="invoiceForm.invoice_number"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Invoice date<input
                                v-model="invoiceForm.invoice_date"
                                type="date"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Due date<input
                                v-model="invoiceForm.due_date"
                                type="date"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm sm:col-span-2"
                            >Received PO item<select
                                v-model="invoiceForm.purchase_order_item_id"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            >
                                <option value="">Select accepted item</option>
                                <option
                                    v-for="i in data?.purchase_orders.find(
                                        (x) =>
                                            String(x.id) ===
                                            invoiceForm.order_id,
                                    )?.items ?? []"
                                    :key="i.id"
                                    :value="String(i.id)"
                                    :disabled="
                                        invoiceRemaining(
                                            data!.purchase_orders.find(
                                                (x) =>
                                                    String(x.id) ===
                                                    invoiceForm.order_id,
                                            )!,
                                            i,
                                        ) <= 0
                                    "
                                >
                                    {{ itemLabel(i) }} — remaining to invoice
                                    {{
                                        invoiceRemaining(
                                            data!.purchase_orders.find(
                                                (x) =>
                                                    String(x.id) ===
                                                    invoiceForm.order_id,
                                            )!,
                                            i,
                                        )
                                    }}
                                </option>
                            </select></label
                        ><label class="text-sm"
                            >Invoice quantity<input
                                v-model="invoiceForm.quantity"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Unit cost (must match PO)<input
                                v-model="invoiceForm.unit_cost"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Tax<input
                                v-model="invoiceForm.tax_total"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Discount<input
                                v-model="invoiceForm.discount_total"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        /></label>
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white"
                            >
                                Save draft invoice
                            </button>
                        </div>
                    </form>
                    <form
                        v-else-if="showReturn"
                        class="grid gap-3 sm:grid-cols-2"
                        @submit.prevent="saveReturn"
                    >
                        <label class="text-sm sm:col-span-2"
                            >Purchase order item<select
                                v-model="returnForm.purchase_order_item_id"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            >
                                <option value="">Select item</option>
                                <option
                                    v-for="line in selectedReturnInvoice?.items ??
                                    []"
                                    :key="line.purchase_order_item_id"
                                    :value="String(line.purchase_order_item_id)"
                                    :disabled="
                                        returnRemaining(
                                            selectedReturnInvoice!,
                                            line.purchase_order_item_id,
                                        ) <= 0
                                    "
                                >
                                    {{
                                        itemLabel(
                                            selectedReturnOrder?.items.find(
                                                (i) =>
                                                    i.id ===
                                                    line.purchase_order_item_id,
                                            ) ??
                                                ({
                                                    id: line.purchase_order_item_id,
                                                    description: null,
                                                    product: null,
                                                    variant: null,
                                                } as POItem),
                                        )
                                    }}
                                    — returnable
                                    {{
                                        returnRemaining(
                                            selectedReturnInvoice!,
                                            line.purchase_order_item_id,
                                        )
                                    }}
                                </option>
                            </select></label
                        ><label class="text-sm"
                            >Return quantity<input
                                v-model="returnForm.quantity"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Return date<input
                                v-model="returnForm.return_date"
                                type="date"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm sm:col-span-2"
                            >Reason<textarea
                                v-model="returnForm.reason"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            ></textarea>
                        </label>
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                class="rounded-lg bg-rose-600 px-4 py-2 text-white"
                            >
                                Post supplier return
                            </button>
                        </div>
                    </form>
                    <form
                        v-else
                        class="grid gap-3 sm:grid-cols-2"
                        @submit.prevent="savePayment"
                    >
                        <label class="text-sm"
                            >Payment date<input
                                v-model="paymentForm.payment_date"
                                type="date"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Amount<input
                                v-model="paymentForm.amount"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800" /></label
                        ><label class="text-sm"
                            >Payment method<select
                                v-model="paymentForm.payment_method"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            >
                                <option value="cash">Cash</option>
                                <option value="bank">Bank</option>
                                <option value="mobile_banking">
                                    Mobile banking
                                </option>
                                <option value="card">Card</option>
                                <option value="other">Other</option>
                            </select></label
                        ><label class="text-sm"
                            >Cash/bank account<select
                                v-model="paymentForm.cash_account_id"
                                required
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                            >
                                <option
                                    v-for="a in data?.cash_accounts ?? []"
                                    :key="a.id"
                                    :value="String(a.id)"
                                >
                                    {{ a.code }} — {{ a.name }}
                                </option>
                            </select></label
                        ><label class="text-sm sm:col-span-2"
                            >Reference<input
                                v-model="paymentForm.reference"
                                class="mt-1 w-full rounded-lg border p-2 dark:bg-slate-800"
                        /></label>
                        <div class="flex justify-end sm:col-span-2">
                            <button
                                class="rounded-lg bg-[var(--ms-primary)] px-4 py-2 text-white"
                            >
                                Post payment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <div
                v-if="profileLoading || profileSupplier"
                class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-950/60 p-4 procurement-modal-backdrop" role="presentation"
                @click.self="profileSupplier = null"
            >
                <div
                    class="max-h-[92vh] w-full max-w-4xl overflow-y-auto rounded-2xl bg-white p-5 shadow-2xl dark:bg-slate-900 procurement-dialog procurement-profile-dialog"
                    role="dialog"
                    aria-modal="true"
                >
                    <div class="mb-5 flex items-start justify-between gap-3 procurement-dialog-head">
                        <div>
                            <h2 class="text-xl font-semibold">
                                Supplier Profile
                            </h2>
                            <p
                                v-if="profileSupplier"
                                class="text-sm text-slate-500"
                            >
                                {{ profileSupplier.name }} ·
                                {{ profileSupplier.supplier_code }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="procurement-close"
                            aria-label="Close supplier profile"
                            @click="profileSupplier = null"
                        >
                            ✕
                        </button>
                    </div>
                    <div
                        v-if="profileLoading"
                        class="py-10 text-center text-sm text-slate-500"
                    >
                        Loading supplier profile…
                    </div>
                    <div v-else-if="profileSupplier" class="space-y-6">
                        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div
                                class="rounded-xl border p-3 dark:border-slate-700"
                            >
                                <p class="text-xs text-slate-500">Status</p>
                                <p class="mt-1 font-semibold capitalize">
                                    {{ profileSupplier.status }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border p-3 dark:border-slate-700"
                            >
                                <p class="text-xs text-slate-500">
                                    Purchase orders
                                </p>
                                <p class="mt-1 font-semibold">
                                    {{ profileSupplier.purchase_orders_count }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border p-3 dark:border-slate-700"
                            >
                                <p class="text-xs text-slate-500">Invoices</p>
                                <p class="mt-1 font-semibold">
                                    {{ profileSupplier.invoices_count }}
                                </p>
                            </div>
                            <div
                                class="rounded-xl border p-3 dark:border-slate-700"
                            >
                                <p class="text-xs text-slate-500">
                                    Credit terms
                                </p>
                                <p class="mt-1 font-semibold">
                                    {{ profileSupplier.credit_days }} days
                                </p>
                            </div>
                        </div>
                        <section class="space-y-3">
                            <h3 class="font-semibold">Purchase history</h3>
                            <div
                                v-if="!profileSupplier.purchase_orders.length"
                                class="rounded-xl border p-4 text-sm text-slate-500 dark:border-slate-700"
                            >
                                No purchase orders are visible for your assigned
                                locations.
                            </div>
                            <div
                                v-else
                                class="overflow-x-auto rounded-xl border dark:border-slate-700"
                            >
                                <table class="procurement-table">
                                    <thead
                                        class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800"
                                    >
                                        <tr>
                                            <th class="p-3">PO number</th>
                                            <th class="p-3">Date</th>
                                            <th class="p-3">Location</th>
                                            <th class="p-3">Total</th>
                                            <th class="p-3">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="po in profileSupplier.purchase_orders"
                                            :key="po.id"
                                            class="border-t dark:border-slate-700"
                                        >
                                            <td class="p-3 font-medium">
                                                {{ po.po_number }}
                                                <p
                                                    class="text-xs font-normal text-slate-500"
                                                >
                                                    Revision
                                                    {{ po.revision_no ?? 1 }}
                                                </p>
                                            </td>
                                            <td class="p-3">
                                                {{ po.order_date || '—' }}
                                            </td>
                                            <td class="p-3">
                                                {{ po.location || '—' }}
                                            </td>
                                            <td class="p-3">
                                                {{ money(po.grand_total) }}
                                            </td>
                                            <td class="p-3 capitalize">
                                                {{
                                                    po.status.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )
                                                }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </section>
                        <section class="space-y-2">
                            <h3 class="font-semibold">Recent activity</h3>
                            <div
                                v-if="!profileSupplier.activity.length"
                                class="rounded-xl border p-4 text-sm text-slate-500 dark:border-slate-700"
                            >
                                No supplier activity recorded yet.
                            </div>
                            <div
                                v-for="entry in profileSupplier.activity"
                                :key="entry.id"
                                class="flex items-start justify-between gap-3 rounded-xl border p-3 text-sm dark:border-slate-700"
                            >
                                <div>
                                    <p class="font-medium">
                                        {{ entry.description }}
                                    </p>
                                    <p
                                        class="text-xs text-slate-500 capitalize"
                                    >
                                        {{ entry.action }}
                                    </p>
                                </div>
                                <time class="shrink-0 text-xs text-slate-500">{{
                                    new Date(entry.created_at).toLocaleString()
                                }}</time>
                            </div>
                        </section>
                        <section class="space-y-2">
                            <h3 class="font-semibold">Business information</h3>
                            <div
                                class="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2 dark:border-slate-700"
                            >
                                <p>
                                    <span class="text-slate-500"
                                        >Legal name:</span
                                    >
                                    {{ profileSupplier.legal_name || '—' }}
                                </p>
                                <p>
                                    <span class="text-slate-500"
                                        >Tax number:</span
                                    >
                                    {{ profileSupplier.tax_number || '—' }}
                                </p>
                                <p>
                                    <span class="text-slate-500">Email:</span>
                                    {{ profileSupplier.email || '—' }}
                                </p>
                                <p>
                                    <span class="text-slate-500">Phone:</span>
                                    {{ profileSupplier.phone || '—' }}
                                </p>
                                <p>
                                    <span class="text-slate-500"
                                        >Payment terms:</span
                                    >
                                    {{ profileSupplier.payment_terms || '—' }}
                                </p>
                                <p>
                                    <span class="text-slate-500">Address:</span>
                                    {{
                                        [
                                            profileSupplier.address,
                                            profileSupplier.city,
                                            profileSupplier.country,
                                        ]
                                            .filter(Boolean)
                                            .join(', ') || '—'
                                    }}
                                </p>
                            </div>
                        </section>
                        <section class="space-y-3">
                            <div class="flex items-center justify-between">
                                <h3 class="font-semibold">Contacts</h3>
                                <span class="text-xs text-slate-500"
                                    >{{
                                        profileSupplier.contacts.length
                                    }}
                                    contact(s)</span
                                >
                            </div>
                            <div
                                v-if="!profileSupplier.contacts.length"
                                class="rounded-xl border p-4 text-sm text-slate-500 dark:border-slate-700"
                            >
                                No additional contacts recorded.
                            </div>
                            <div
                                v-for="contact in profileSupplier.contacts"
                                :key="contact.id"
                                class="flex items-center justify-between gap-3 rounded-xl border p-3 dark:border-slate-700"
                            >
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ contact.name }}
                                        <span
                                            v-if="contact.is_primary"
                                            class="ml-1 rounded bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800"
                                            >Primary</span
                                        >
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ contact.designation || 'Contact' }} ·
                                        {{
                                            contact.email ||
                                            contact.phone ||
                                            'No contact details'
                                        }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    class="text-sm text-rose-600 hover:underline"
                                    @click="deleteSupplierContact(contact)"
                                >
                                    Delete
                                </button>
                            </div>
                            <form
                                class="grid gap-2 rounded-xl border p-3 sm:grid-cols-2 dark:border-slate-700"
                                @submit.prevent="addSupplierContact"
                            >
                                <input
                                    v-model="contactForm.name"
                                    required
                                    placeholder="Contact name"
                                    class="rounded-lg border p-2 text-sm dark:bg-slate-800"
                                /><input
                                    v-model="contactForm.designation"
                                    placeholder="Designation"
                                    class="rounded-lg border p-2 text-sm dark:bg-slate-800"
                                /><input
                                    v-model="contactForm.email"
                                    type="email"
                                    placeholder="Email"
                                    class="rounded-lg border p-2 text-sm dark:bg-slate-800"
                                /><input
                                    v-model="contactForm.phone"
                                    placeholder="Phone"
                                    class="rounded-lg border p-2 text-sm dark:bg-slate-800"
                                /><label
                                    class="flex items-center gap-2 text-sm sm:col-span-2"
                                    ><input
                                        v-model="contactForm.is_primary"
                                        type="checkbox"
                                    />
                                    Set as primary contact</label
                                >
                                <div class="sm:col-span-2">
                                    <button
                                        :disabled="profileSaving"
                                        class="rounded-lg bg-[var(--ms-primary)] px-3 py-2 text-sm text-white disabled:opacity-50"
                                    >
                                        Add contact
                                    </button>
                                </div>
                            </form>
                        </section>
                        <section class="space-y-3">
                            <h3 class="font-semibold">Supplier documents</h3>
                            <div
                                v-if="!profileSupplier.documents.length"
                                class="rounded-xl border p-4 text-sm text-slate-500 dark:border-slate-700"
                            >
                                No supplier documents uploaded.
                            </div>
                            <div
                                v-for="doc in profileSupplier.documents"
                                :key="doc.id"
                                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border p-3 dark:border-slate-700"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium">
                                        {{ doc.original_name }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ doc.category.replaceAll('_', ' ') }}
                                        · {{ formatBytes(doc.size) }} ·
                                        {{
                                            doc.expires_at
                                                ? `Expires ${doc.expires_at}`
                                                : 'No expiry date'
                                        }}
                                    </p>
                                </div>
                                <div class="flex gap-3 text-sm">
                                    <a
                                        class="text-[var(--ms-primary)] hover:underline"
                                        :href="`/api/v1/backend/procurement/suppliers/${profileSupplier.id}/documents/${doc.id}/download`"
                                        >Download</a
                                    ><button
                                        type="button"
                                        class="text-rose-600 hover:underline"
                                        @click="deleteSupplierDocument(doc)"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                            <div
                                class="grid gap-2 rounded-xl border p-3 sm:grid-cols-3 dark:border-slate-700"
                            >
                                <select
                                    v-model="documentCategory"
                                    class="rounded-lg border p-2 text-sm dark:bg-slate-800"
                                >
                                    <option value="other">Other</option>
                                    <option value="trade_license">
                                        Trade license
                                    </option>
                                    <option value="tax_certificate">
                                        Tax certificate
                                    </option>
                                    <option value="bank_document">
                                        Bank document
                                    </option>
                                    <option value="agreement">Agreement</option>
                                    <option value="identity">
                                        Identity
                                    </option></select
                                ><input
                                    v-model="documentExpiry"
                                    type="date"
                                    class="rounded-lg border p-2 text-sm dark:bg-slate-800"
                                /><input
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,.webp"
                                    :disabled="profileSaving"
                                    class="text-sm"
                                    @change="uploadSupplierDocument"
                                />
                            </div>
                            <p class="text-xs text-slate-500">
                                PDF, JPG, PNG or WebP · maximum 10 MB. Documents
                                are stored privately and require backend
                                permission to download.
                            </p>
                        </section>
                    </div>
                </div>
            </div>
            <div v-if="recordPreview" class="procurement-modal-backdrop fixed inset-0 z-[70] flex items-center justify-center p-4" role="presentation" @click.self="recordPreview = null">
                <section class="procurement-dialog procurement-preview-dialog" role="dialog" aria-modal="true" aria-labelledby="procurement-preview-title">
                    <header class="procurement-dialog-head">
                        <div>
                            <p class="procurement-dialog-eyebrow">PROCUREMENT RECORD</p>
                            <h2 id="procurement-preview-title">{{ recordPreview.title }}</h2>
                            <p>Record details and current saved values.</p>
                        </div>
                        <button type="button" class="procurement-close" aria-label="Close details" @click="recordPreview = null"><Icon name="x" :size="18" /></button>
                    </header>
                    <div class="procurement-preview-body">
                        <div v-for="entry in recordPreview.entries" :key="entry.label" class="procurement-preview-field">
                            <span>{{ entry.label }}</span>
                            <strong>{{ entry.value }}</strong>
                        </div>
                        <p v-if="!recordPreview.entries.length" class="py-8 text-center text-sm text-slate-500">No additional details available.</p>
                    </div>
                    <footer class="procurement-dialog-footer">
                        <button type="button" class="procurement-footer-secondary" @click="recordPreview = null">Close</button>
                    </footer>
                </section>
            </div>
            </Teleport>
        </section>
    </ErpLayout>
</template>

<style scoped>
/* Procurement uses the same page geometry and visual language as Orders Management. */
.erp-content .procurement-page {
    display: flex;
    flex-direction: column;
    gap: 18px;
    min-width: 0;
}
.erp-content .procurement-page .orders-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 20px;
    margin: 0;
    padding: 0;
}
.erp-content .procurement-page .orders-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 14px;
    color: var(--ms-text-muted, #788397);
    font-size: 12px;
    font-weight: 600;
}
.erp-content .procurement-page .orders-breadcrumb a {
    color: inherit;
    text-decoration: none;
}
.erp-content .procurement-page .orders-title {
    display: flex;
    align-items: center;
    gap: 14px;
}
.erp-content .procurement-page .orders-title-icon {
    display: grid !important;
    place-items: center;
    width: 42px !important;
    height: 42px !important;
    min-width: 42px !important;
    flex: 0 0 42px !important;
    border: 1px solid color-mix(in srgb, var(--ms-primary) 18%, var(--ms-border)) !important;
    border-radius: 12px !important;
    background: var(--ms-primary-soft) !important;
    color: var(--ms-primary) !important;
    visibility: visible !important;
}
.erp-content .procurement-page .orders-title h1 {
    margin: 0;
    color: var(--ms-text-heading);
    font-size: clamp(24px, 2.2vw, 32px);
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.04em;
}
.erp-content .procurement-page .orders-title p {
    margin: 5px 0 0;
    color: var(--ms-text-secondary);
    font-size: 13px;
    line-height: 1.5;
}
.erp-content .procurement-page .procurement-header-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
}
.erp-content .procurement-page .orders-primary,
.erp-content .procurement-page .orders-secondary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 15px;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 13px;
    line-height: 1;
    font-weight: 650;
    cursor: pointer;
    transition: .15s ease;
    text-decoration: none;
    white-space: nowrap;
}
.erp-content .procurement-page .orders-primary {
    border-color: var(--ms-primary) !important;
    background: var(--ms-primary) !important;
    color: #fff !important;
    box-shadow: none !important;
}
.erp-content .procurement-page .orders-primary:hover:not(:disabled) {
    background: var(--ms-primary-hover, #07865f) !important;
    transform: translateY(-1px);
}
.erp-content .procurement-page .orders-secondary {
    border-color: var(--ms-border-strong) !important;
    background: var(--ms-surface) !important;
    color: var(--ms-text-heading) !important;
}
.erp-content .procurement-page .orders-secondary:hover:not(:disabled) {
    border-color: var(--ms-border-strong);
    background: var(--ms-surface-muted) !important;
}
.erp-content .procurement-page .procurement-metrics {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 14px;
}
.erp-content .procurement-page .procurement-metrics article {
    min-width: 0;
    min-height: 78px;
    padding: 12px 14px;
    border: 1px solid var(--ms-border);
    border-radius: 12px;
    background: var(--ms-surface);
    box-shadow: var(--ms-shadow-card);
}
.erp-content .procurement-page .procurement-metrics article > strong {
    display: block;
    margin-top: 9px;
    color: var(--ms-text-heading);
    font-size: 21px;
    line-height: 1.2;
}
.erp-content .procurement-page .procurement-panel {
    overflow: hidden;
    border: 1px solid var(--ms-border) !important;
    border-radius: 16px;
    background: var(--ms-surface) !important;
    box-shadow: 0 8px 24px #10204006;
}
.erp-content .procurement-page .orders-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 20px 22px;
    border-bottom: 1px solid var(--ms-border);
}
.erp-content .procurement-page .orders-panel-head h2 {
    margin: 0;
    color: var(--ms-text-heading);
    font-size: 17px;
    font-weight: 700;
}
.erp-content .procurement-page .orders-panel-head p {
    margin: 5px 0 0;
    color: var(--ms-text-secondary);
    font-size: 13px;
}
.erp-content .procurement-page .procurement-panel-head-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-wrap: wrap;
}
.erp-content .procurement-page .orders-count {
    display: inline-flex;
    align-items: center;
    min-height: 30px;
    padding: 6px 10px;
    border-radius: 999px;
    background: var(--ms-surface-muted);
    color: var(--ms-text-secondary);
    font-size: 11px;
    white-space: nowrap;
}
.erp-content .procurement-page .procurement-export {
    min-height: 36px;
    padding: 0 12px;
    font-size: 12px;
}
.erp-content .procurement-page .procurement-toolbar {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 15px 22px;
    border-bottom: 1px solid var(--ms-border);
}
.erp-content .procurement-page .orders-search {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 180px;
    height: 42px;
    padding: 0 12px;
    border: 1px solid var(--ms-border);
    border-radius: 11px;
    background: var(--ms-surface);
    color: var(--ms-text-muted);
}
.erp-content .procurement-page .orders-search input {
    width: 100%;
    min-width: 0;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--ms-text-heading);
    font-size: 13px;
}
.erp-content .procurement-page .orders-filter {
    display: flex;
    align-items: center;
    gap: 9px;
    color: var(--ms-text-secondary);
    font-size: 12px;
    white-space: nowrap;
}
.erp-content .procurement-page .orders-filter select {
    min-width: 145px;
    height: 42px;
    padding: 0 11px;
    border: 1px solid var(--ms-border);
    border-radius: 10px;
    background: var(--ms-surface);
    color: var(--ms-text-heading);
    font: inherit;
    font-size: 13px;
}
.erp-content .procurement-page .procurement-tabs {
    display: flex;
    align-items: center;
    gap: 4px;
    overflow-x: auto;
    padding: 10px 16px;
    border: 0 !important;
    border-bottom: 1px solid var(--ms-border) !important;
    border-radius: 0 !important;
    background: transparent !important;
    box-shadow: none !important;
    scrollbar-width: thin;
}
.erp-content .procurement-page .procurement-tab {
    flex: 0 0 auto;
    min-height: 40px;
    padding: 0 14px;
    border: 0 !important;
    border-radius: 9px;
    background: transparent;
    color: var(--ms-text-secondary);
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
}
.erp-content .procurement-page .procurement-tab:hover {
    background: var(--ms-surface-muted);
    color: var(--ms-text-heading);
}
.erp-content .procurement-page .procurement-tab.active {
    border: 0 !important;
    background: var(--ms-primary) !important;
    color: #fff !important;
}
.erp-content .procurement-page .procurement-table-wrap {
    max-width: 100%;
    overflow-x: auto;
    border: 0 !important;
    border-radius: 0 !important;
    background: var(--ms-surface) !important;
    box-shadow: none !important;
    -webkit-overflow-scrolling: touch;
}
.erp-content .procurement-page .orders-table {
    width: 100%;
    min-width: 720px;
    border-collapse: collapse;
    white-space: nowrap;
    text-align: left;
}
.erp-content .procurement-page .orders-table th {
    height: auto;
    padding: 12px 16px;
    border: 0;
    background: var(--ms-table-header-bg) !important;
    color: var(--ms-text-secondary);
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .08em;
    white-space: nowrap;
}
.erp-content .procurement-page .orders-table td {
    padding: 14px 16px;
    border: 0;
    border-top: 1px solid var(--ms-border);
    color: var(--ms-text-body);
    font-size: 12px;
    vertical-align: middle;
}
.erp-content .procurement-page .orders-table td strong,
.erp-content .procurement-page .orders-table td b {
    color: var(--ms-text-heading);
    font-weight: 650;
}
.erp-content .procurement-page .orders-table td p {
    margin: 4px 0 0;
    color: var(--ms-text-muted);
    font-size: 11px;
}
.erp-content .procurement-page .orders-table tbody tr:hover {
    background: var(--ms-table-row-hover);
}
.erp-content .procurement-page .orders-row-actions {
    display: flex;
    align-items: center;
    gap: 5px;
}
.erp-content .procurement-page .orders-row-actions button {
    display: grid;
    place-items: center;
    width: 32px;
    height: 32px;
    padding: 0;
    border: 1px solid var(--ms-border);
    border-radius: 8px;
    background: var(--ms-surface);
    color: var(--ms-text-secondary);
    cursor: pointer;
    transition: .15s ease;
}
.erp-content .procurement-page .orders-row-actions button:hover {
    border-color: color-mix(in srgb, var(--ms-primary) 35%, var(--ms-border));
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.erp-content .procurement-page .orders-empty {
    height: 140px;
    text-align: center;
    color: var(--ms-text-secondary);
}
.erp-content .procurement-page .orders-empty > * {
    display: block;
    margin: 5px auto;
}
/* Premium procurement register refinement */
.erp-content .procurement-page .procurement-panel {
    border-radius: 18px;
    box-shadow: 0 10px 30px rgba(16, 24, 40, .045), 0 1px 2px rgba(16, 24, 40, .025);
}
.erp-content .procurement-page .orders-panel-head {
    min-height: 88px;
    padding: 21px 24px;
    background: linear-gradient(115deg, color-mix(in srgb, var(--ms-primary-soft) 34%, var(--ms-surface)), var(--ms-surface) 62%);
}
.erp-content .procurement-page .procurement-section-eyebrow {
    display: block;
    margin-bottom: 6px;
    color: var(--ms-primary);
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .13em;
}
.erp-content .procurement-page .orders-panel-head h2 {
    font-size: 19px;
    font-weight: 760;
    letter-spacing: -.035em;
}
.erp-content .procurement-page .orders-panel-head p {
    max-width: 620px;
    margin-top: 6px;
    line-height: 1.55;
}
.erp-content .procurement-page .orders-count {
    min-height: 34px;
    padding: 7px 12px;
    border: 1px solid var(--ms-border);
    background: var(--ms-surface-muted);
    font-weight: 650;
}
.erp-content .procurement-page .procurement-export {
    min-height: 39px;
    padding: 0 14px;
    border-radius: 10px;
    font-weight: 700;
}
.erp-content .procurement-page .procurement-toolbar {
    display: grid;
    grid-template-columns: minmax(240px, 1fr) minmax(190px, 230px);
    gap: 14px;
    padding: 16px 22px;
    background: color-mix(in srgb, var(--ms-surface-muted) 34%, var(--ms-surface));
}
.erp-content .procurement-page .orders-search {
    height: 46px;
    border-radius: 12px;
    padding: 0 14px;
    background: var(--ms-surface);
    box-shadow: 0 1px 2px rgba(16,24,40,.025);
    transition: border-color .16s ease, box-shadow .16s ease;
}
.erp-content .procurement-page .orders-search:focus-within {
    border-color: color-mix(in srgb, var(--ms-primary) 58%, var(--ms-border));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--ms-primary) 11%, transparent);
}
.erp-content .procurement-page .orders-filter {
    justify-content: space-between;
    gap: 12px;
    font-weight: 650;
}
.erp-content .procurement-page .orders-filter select {
    min-width: 150px;
    height: 46px;
    border-radius: 12px;
    font-weight: 600;
}
.erp-content .procurement-page .procurement-tabs {
    gap: 7px;
    padding: 12px 18px;
    background: var(--ms-surface) !important;
}
.erp-content .procurement-page .procurement-tab {
    min-height: 42px;
    padding: 0 15px;
    border: 1px solid transparent !important;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
    transition: color .16s ease, background .16s ease, border-color .16s ease;
}
.erp-content .procurement-page .procurement-tab:hover {
    border-color: var(--ms-border) !important;
}
.erp-content .procurement-page .procurement-tab.active {
    border-color: color-mix(in srgb, var(--ms-primary) 24%, transparent) !important;
    background: var(--ms-primary-soft) !important;
    color: var(--ms-primary) !important;
    box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--ms-primary) 5%, transparent);
}
.erp-content .procurement-page .procurement-table-wrap {
    background: var(--ms-surface) !important;
}
.erp-content .procurement-page .orders-table {
    min-width: 760px;
}
.erp-content .procurement-page .orders-table th {
    height: 44px;
    padding: 12px 17px;
    font-size: 9px;
    letter-spacing: .09em;
}
.erp-content .procurement-page .orders-table td {
    padding: 16px 17px;
    line-height: 1.5;
}
.erp-content .procurement-page .orders-table tbody tr {
    transition: background .14s ease;
}
.erp-content .procurement-page .orders-table tbody tr:hover {
    background: color-mix(in srgb, var(--ms-primary-soft) 32%, var(--ms-surface)) !important;
}
.erp-content .procurement-page .orders-row-actions button {
    width: 35px;
    height: 35px;
    border-radius: 10px;
}
.erp-content .procurement-page .orders-empty {
    height: 168px;
    padding: 32px 16px;
    color: var(--ms-text-secondary);
}
@media (max-width: 760px) {
    .erp-content .procurement-page .procurement-toolbar {
        grid-template-columns: minmax(0, 1fr);
        padding: 13px 14px;
    }
    .erp-content .procurement-page .orders-panel-head {
        padding: 17px 16px;
    }
}
@media (max-width: 1050px) {
    .erp-content .procurement-page .procurement-metrics {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 760px) {
    .erp-content .procurement-page .orders-hero {
        align-items: flex-start;
        flex-direction: column;
    }
    .erp-content .procurement-page .procurement-header-actions {
        justify-content: flex-start;
        width: 100%;
    }
    .erp-content .procurement-page .procurement-toolbar {
        align-items: stretch;
        flex-direction: column;
    }
    .erp-content .procurement-page .orders-filter {
        justify-content: space-between;
    }
    .erp-content .procurement-page .orders-filter select {
        flex: 1;
    }
}
@media (max-width: 480px) {
    .erp-content .procurement-page .orders-panel-head {
        align-items: flex-start;
        flex-direction: column;
        padding: 14px;
    }
    .erp-content .procurement-page .procurement-header-actions {
        display: grid;
        grid-template-columns: 1fr;
    }
    .erp-content .procurement-page .procurement-header-actions button {
        width: 100%;
    }
    .erp-content .procurement-page .procurement-metrics {
        grid-template-columns: 1fr;
    }
}


/* Procurement dialogs follow the Accounts & Finance centered, portalled modal pattern. */
.procurement-modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1200;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(8, 18, 32, .62);
    backdrop-filter: blur(7px);
    -webkit-backdrop-filter: blur(7px);
    overscroll-behavior: contain;
}
.procurement-dialog {
    display: flex;
    flex-direction: column;
    width: min(860px, 100%);
    max-height: min(91dvh, 920px);
    min-height: 0;
    overflow: hidden;
    border: 1px solid #e5eaf0;
    border-radius: 20px;
    background: #fff;
    color: #172033;
    box-shadow: 0 28px 90px rgba(2, 8, 23, .28);
    animation: procurement-dialog-in .2s cubic-bezier(.2,.75,.25,1);
}
.procurement-profile-dialog { width: min(1120px, 100%); }
.procurement-dialog-head {
    position: sticky;
    top: 0;
    z-index: 3;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex: 0 0 auto;
    min-height: 88px;
    margin: 0 !important;
    padding: 18px 24px;
    border-bottom: 1px solid #e7edf0;
    background: linear-gradient(120deg, #effaf4 0%, #fff 70%);
}
.procurement-dialog-head h2 {
    margin: 0;
    color: #172033;
    font-size: 20px;
    font-weight: 780;
    letter-spacing: -.035em;
}
.procurement-dialog-head p:not(.procurement-dialog-eyebrow) {
    margin: 5px 0 0;
    color: #7b8794;
    font-size: 11px;
    line-height: 1.5;
}
.procurement-dialog-eyebrow {
    margin: 0 0 5px;
    color: #07845e;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: .13em;
}
.procurement-close {
    display: grid;
    place-items: center;
    flex: 0 0 38px;
    width: 38px;
    height: 38px;
    border: 1px solid #e0e7ec;
    border-radius: 11px;
    background: #fff;
    color: #667085;
    cursor: pointer;
}
.procurement-dialog > form {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-content: start;
    gap: 13px;
    min-height: 0;
    max-height: calc(min(91dvh, 920px) - 88px);
    overflow-y: auto;
    padding: 22px 24px 0;
    scrollbar-gutter: stable;
}
.procurement-dialog > form label {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    gap: 7px;
    min-width: 0;
    color: #475467;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.4;
}
.procurement-dialog > form input:not([type=checkbox]):not([type=radio]),
.procurement-dialog > form select,
.procurement-dialog > form textarea {
    width: 100%;
    min-height: 42px;
    margin: 0;
    padding: 10px 12px;
    border: 1px solid #dce3eb;
    border-radius: 10px;
    outline: none;
    background: #fff;
    color: #253247;
    font-size: 12px;
    font-weight: 550;
    box-sizing: border-box;
}
.procurement-dialog > form textarea { min-height: 88px; resize: vertical; }
.procurement-dialog > form input:focus,
.procurement-dialog > form select:focus,
.procurement-dialog > form textarea:focus {
    border-color: #079b6b;
    box-shadow: 0 0 0 3px rgba(7,155,107,.11);
}
.procurement-dialog > form > div:last-child {
    position: sticky;
    bottom: 0;
    z-index: 2;
    display: flex;
    justify-content: flex-end;
    gap: 9px;
    margin: 7px -24px 0;
    padding: 13px 24px max(16px, env(safe-area-inset-bottom));
    border-top: 1px solid #e8edf1;
    background: rgba(255,255,255,.97);
    backdrop-filter: blur(8px);
}
.procurement-dialog > form > div:last-child button {
    min-height: 40px;
    padding: 9px 16px;
    border: 1px solid #dfe6eb;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 750;
}
.procurement-dialog > form > div:last-child button[type=submit],
.procurement-dialog > form > div:last-child button:not([type=button]) {
    border-color: #079b6b;
    background: #079b6b;
    color: #fff;
}
.procurement-profile-dialog > .space-y-6 {
    min-height: 0;
    overflow-y: auto;
    padding: 20px 24px 24px;
}
.procurement-preview-dialog { width: min(650px, 100%); }
.procurement-preview-body {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
    overflow-y: auto;
    padding: 20px 24px;
}
.procurement-preview-field {
    min-width: 0;
    padding: 11px 13px;
    border: 1px solid #e8edf1;
    border-radius: 11px;
    background: #fbfcfd;
}
.procurement-preview-field span {
    display: block;
    margin-bottom: 5px;
    color: #84909d;
    font-size: 9px;
    font-weight: 750;
    letter-spacing: .06em;
    text-transform: uppercase;
}
.procurement-preview-field strong {
    display: block;
    overflow-wrap: anywhere;
    color: #344054;
    font-size: 12px;
    font-weight: 650;
}
.procurement-dialog-footer {
    display: flex;
    justify-content: flex-end;
    padding: 13px 24px;
    border-top: 1px solid #e8edf1;
}
.procurement-footer-secondary {
    min-height: 39px;
    padding: 8px 17px;
    border: 1px solid #dfe6eb;
    border-radius: 10px;
    background: #fff;
    color: #344054;
    font-size: 12px;
    font-weight: 700;
}
:global(.madina-procurement-toast),
:global(.madina-procurement-dialog) {
    border: 1px solid #e5eaf0 !important;
    border-radius: 15px !important;
    font-family: inherit !important;
    box-shadow: 0 16px 45px rgba(15,23,42,.17) !important;
}
:global(.madina-procurement-confirm) {
    border-radius: 9px !important;
    background: #079b6b !important;
    font-weight: 700 !important;
}
:global(.madina-procurement-cancel) { border-radius: 9px !important; font-weight: 700 !important; }

/* Every tab's Actions column uses the same compact icon-button language. */
.erp-content .procurement-page .procurement-table td:last-child .flex,
.erp-content .procurement-page .procurement-table td:last-child > div {
    align-items: center;
}
.erp-content .procurement-page .procurement-table td:last-child button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 33px;
    padding: 6px 10px;
    border: 1px solid var(--ms-border);
    border-radius: 9px;
    background: var(--ms-surface);
    color: var(--ms-text-secondary);
    font-size: 10px;
    font-weight: 700;
    line-height: 1.2;
    white-space: nowrap;
    cursor: pointer;
    transition: border-color .15s ease, background .15s ease, color .15s ease, transform .15s ease;
}
.erp-content .procurement-page .procurement-table td:last-child button:hover {
    transform: translateY(-1px);
    border-color: color-mix(in srgb, var(--ms-primary) 35%, var(--ms-border));
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions button {
    width: 35px;
    height: 35px;
    padding: 0;
}
.erp-content .procurement-page .procurement-table td:last-child {
    min-width: 132px;
}
.erp-content .procurement-page .procurement-table th:last-child { min-width: 132px; }
@keyframes procurement-dialog-in {
    from { opacity: 0; transform: translateY(9px) scale(.99); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}
@media (max-width: 700px) {
    .procurement-modal-backdrop { align-items: flex-end; padding: 8px; }
    .procurement-dialog,
    .procurement-profile-dialog { width: 100%; max-width: 100%; max-height: 94dvh; border-radius: 18px 18px 11px 11px; }
    .procurement-dialog-head { min-height: 74px; padding: 15px 17px; }
    .procurement-dialog-head h2 { font-size: 17px; }
    .procurement-dialog > form { max-height: calc(94dvh - 74px); padding: 16px 17px 0; }
    .procurement-dialog > form > div:last-child { margin-left: -17px; margin-right: -17px; padding-left: 17px; padding-right: 17px; }
    .procurement-profile-dialog > .space-y-6 { padding: 15px 17px 20px; }
    .procurement-preview-body { grid-template-columns: 1fr; padding: 15px 17px; }
    .procurement-dialog-footer { padding: 12px 17px max(14px, env(safe-area-inset-bottom)); }
}
/* Premium procurement modal system: neutralize inherited/dark utility borders. */
.procurement-modal-backdrop {
    background: rgba(11, 22, 36, .58);
    backdrop-filter: blur(9px) saturate(112%);
    -webkit-backdrop-filter: blur(9px) saturate(112%);
}
.procurement-dialog {
    border: 1px solid rgba(226, 232, 240, .92) !important;
    border-radius: 22px;
    box-shadow: 0 32px 100px rgba(15, 23, 42, .30), 0 4px 16px rgba(15, 23, 42, .08);
}
.procurement-dialog-head {
    background: linear-gradient(115deg, #effaf5 0%, #f8fcfa 42%, #fff 100%);
    border-bottom-color: #e9f0ed;
}
.procurement-dialog .border,
.procurement-dialog [class~="dark:border-slate-700"] {
    border-color: #e6edf0 !important;
}
.procurement-dialog .rounded-xl.border,
.procurement-dialog .rounded-lg.border,
.procurement-dialog .rounded-2xl.border {
    border: 1px solid #e6edf0 !important;
    border-radius: 14px !important;
    background: #fbfdfc;
    box-shadow: 0 1px 2px rgba(16, 24, 40, .025);
}
.procurement-dialog .space-y-6 > div.grid > div {
    border: 1px solid #e6edf0 !important;
    border-radius: 14px !important;
    background: linear-gradient(145deg, #fff 0%, #fbfdfc 100%);
    padding: 14px !important;
}
.procurement-dialog form label {
    color: #526174;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: -.01em;
}
.procurement-dialog form input:not([type=checkbox]):not([type=radio]),
.procurement-dialog form select,
.procurement-dialog form textarea {
    border: 1px solid #dfe7e9 !important;
    border-radius: 11px !important;
    background: #fff !important;
    color: #253247 !important;
    box-shadow: 0 1px 2px rgba(16, 24, 40, .025);
    transition: border-color .16s ease, box-shadow .16s ease, background .16s ease;
}
.procurement-dialog form input:not([type=checkbox]):not([type=radio]):hover,
.procurement-dialog form select:hover,
.procurement-dialog form textarea:hover {
    border-color: #c7d8d2 !important;
}
.procurement-dialog form input:not([type=checkbox]):not([type=radio]):focus,
.procurement-dialog form select:focus,
.procurement-dialog form textarea:focus {
    border-color: #079b6b !important;
    outline: 0;
    box-shadow: 0 0 0 3px rgba(7, 155, 107, .10) !important;
}
.procurement-dialog .procurement-dialog-head h2 { font-size: 21px; }
.procurement-dialog .procurement-close {
    width: 40px;
    height: 40px;
    border: 1px solid #e3ebe8;
    border-radius: 12px;
    background: rgba(255,255,255,.88);
    transition: .16s ease;
}
.procurement-dialog .procurement-close:hover {
    border-color: #c6e8da;
    background: #effaf5;
    color: #07845e;
    transform: rotate(3deg);
}
.procurement-dialog > form > div:last-child {
    border-top: 1px solid #e9efed;
    box-shadow: 0 -8px 18px rgba(15, 23, 42, .025);
}
.procurement-dialog > form > div:last-child button {
    min-height: 42px;
    border-radius: 11px;
    transition: transform .15s ease, box-shadow .15s ease, background .15s ease;
}
.procurement-dialog > form > div:last-child button[type=submit]:hover,
.procurement-dialog > form > div:last-child button:not([type=button]):hover {
    transform: translateY(-1px);
    box-shadow: 0 7px 16px rgba(7, 155, 107, .18);
}
.procurement-profile-dialog > .space-y-6 {
    padding-top: 22px;
}
.procurement-profile-dialog .space-y-6 h3 {
    color: #243247;
    font-size: 14px;
    font-weight: 800;
    letter-spacing: -.015em;
}
.procurement-profile-dialog table {
    border: 1px solid #e6edf0 !important;
    border-radius: 13px;
    overflow: hidden;
}
.procurement-profile-dialog table th {
    background: #f5f8f8;
    color: #738092;
    font-weight: 750;
}
.procurement-profile-dialog table td,
.procurement-profile-dialog table th {
    border-color: #edf1f2 !important;
}
.procurement-preview-field {
    border-color: #e6edf0;
    border-radius: 13px;
    background: #fbfdfc;
}
.erp-content .procurement-page .procurement-hero-actions .procurement-create-action {
    min-height: 48px;
    gap: 10px;
    padding: 0 17px;
    border-radius: 13px;
    font-size: 12px;
    font-weight: 780;
    box-shadow: 0 2px 5px rgba(15, 23, 42, .035);
}
.erp-content .procurement-page .procurement-hero-actions .procurement-create-action > svg,
.erp-content .procurement-page .procurement-hero-actions .procurement-create-action :deep(svg) {
    flex: 0 0 auto;
}
.erp-content .procurement-page .procurement-hero-actions .procurement-create-secondary {
    border-color: #e1e9e7;
    background: linear-gradient(180deg, #fff 0%, #fbfdfc 100%);
}
.erp-content .procurement-page .procurement-hero-actions .procurement-create-primary {
    background: linear-gradient(135deg, #0ba574 0%, #07885f 100%);
    box-shadow: 0 8px 18px rgba(7, 155, 107, .18);
}
.erp-content .procurement-page .procurement-hero-actions .procurement-create-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 9px 20px rgba(15, 23, 42, .09);
}
@media (max-width: 700px) {
    .procurement-dialog { border-radius: 20px 20px 12px 12px; }
    .procurement-dialog-head h2 { font-size: 18px; }
    .procurement-dialog .space-y-6 > div.grid > div { padding: 12px !important; }
}
@media (prefers-reduced-motion: reduce) {
    .procurement-dialog { animation: none; }
}


/* Procurement workspace actions + unified tabbed register */
.erp-content .procurement-page .orders-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 22px;
    padding: 23px 25px;
    border-bottom: 1px solid var(--ms-border);
    background:
        radial-gradient(circle at 0% 0%, rgba(7,155,107,.07), transparent 34%),
        var(--ms-surface);
}
.erp-content .procurement-page .procurement-panel-head-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 9px;
    min-width: 0;
}
.erp-content .procurement-page .procurement-create-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 41px;
    padding: 0 13px;
    border: 1px solid var(--ms-border);
    border-radius: 11px;
    background: var(--ms-surface);
    color: var(--ms-text);
    font-size: 11px;
    font-weight: 750;
    white-space: nowrap;
    cursor: pointer;
    transition: transform .16s ease, box-shadow .16s ease, border-color .16s ease, background .16s ease;
}
.erp-content .procurement-page .procurement-create-action:hover {
    transform: translateY(-1px);
    border-color: color-mix(in srgb, var(--ms-primary) 38%, var(--ms-border));
    box-shadow: 0 5px 14px rgba(15,23,42,.07);
}
.erp-content .procurement-page .procurement-create-secondary {
    background: var(--ms-surface);
    color: var(--ms-text);
}
.erp-content .procurement-page .procurement-create-secondary:hover {
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.erp-content .procurement-page .procurement-create-primary {
    border-color: var(--ms-primary);
    background: var(--ms-primary);
    color: #fff;
    box-shadow: 0 5px 13px rgba(7,155,107,.16);
}
.erp-content .procurement-page .procurement-create-primary:hover {
    border-color: color-mix(in srgb, var(--ms-primary) 82%, #000);
    background: color-mix(in srgb, var(--ms-primary) 90%, #000);
    color: #fff;
}
.erp-content .procurement-page .procurement-tabs {
    position: relative;
    display: flex;
    align-items: center;
    gap: 7px;
    padding: 13px 18px;
    border-bottom: 1px solid var(--ms-border);
    background: var(--ms-surface-muted, #f8fafb);
    overflow-x: auto;
    overflow-y: hidden;
    scrollbar-width: thin;
    scrollbar-color: #c5ced6 transparent;
    -webkit-overflow-scrolling: touch;
}
.erp-content .procurement-page .procurement-tab {
    position: relative;
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 42px;
    padding: 0 15px;
    border: 1px solid transparent !important;
    border-radius: 11px;
    background: transparent;
    color: var(--ms-text-secondary);
    font-size: 11px;
    font-weight: 750;
    letter-spacing: .005em;
    white-space: nowrap;
    cursor: pointer;
    transition: color .16s ease, background .16s ease, border-color .16s ease, box-shadow .16s ease;
}
.erp-content .procurement-page .procurement-tab:hover {
    border-color: var(--ms-border) !important;
    background: var(--ms-surface);
    color: var(--ms-text);
}
.erp-content .procurement-page .procurement-tab.active {
    border-color: rgba(7,155,107,.13) !important;
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
    box-shadow: inset 0 0 0 1px rgba(7,155,107,.025);
}
.erp-content .procurement-page .procurement-table-wrap {
    max-width: 100%;
    overflow-x: auto;
    overflow-y: hidden;
    background: var(--ms-surface);
    scrollbar-width: thin;
    scrollbar-color: #c5ced6 transparent;
    -webkit-overflow-scrolling: touch;
}
.erp-content .procurement-page .procurement-table {
    width: 100%;
    min-width: 760px;
    border-collapse: separate;
    border-spacing: 0;
}
.erp-content .procurement-page .procurement-table thead th {
    padding: 14px 16px;
    border-top: 0;
    border-bottom: 1px solid var(--ms-border);
    background: var(--ms-surface-muted, #f4f6f8);
    color: var(--ms-text-secondary);
    font-size: 9px;
    font-weight: 850;
    letter-spacing: .065em;
    line-height: 1.4;
    text-transform: uppercase;
    white-space: nowrap;
}
.erp-content .procurement-page .procurement-table tbody td {
    padding: 15px 16px;
    border-bottom: 1px solid var(--ms-border);
    color: var(--ms-text);
    font-size: 12px;
    line-height: 1.45;
    vertical-align: middle;
}
.erp-content .procurement-page .procurement-table tbody tr:last-child td {
    border-bottom: 0;
}
.erp-content .procurement-page .procurement-table tbody tr:hover td {
    background: color-mix(in srgb, var(--ms-primary-soft) 25%, var(--ms-surface));
}
.erp-content .procurement-page .procurement-table th:last-child,
.erp-content .procurement-page .procurement-table td:last-child {
    min-width: 125px;
    text-align: right;
}
.erp-content .procurement-page .procurement-table td:last-child > div {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end;
    gap: 7px;
}
.erp-content .procurement-page .procurement-table td:last-child button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 35px;
    padding: 7px 11px;
    border: 1px solid var(--ms-border);
    border-radius: 10px;
    background: var(--ms-surface);
    color: var(--ms-text-secondary);
    font-size: 10px;
    font-weight: 750;
    line-height: 1.2;
    white-space: nowrap;
    cursor: pointer;
    transition: all .15s ease;
}
.erp-content .procurement-page .procurement-table td:last-child button:hover {
    border-color: color-mix(in srgb, var(--ms-primary) 38%, var(--ms-border));
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions button {
    width: 36px;
    min-width: 36px;
    height: 36px;
    padding: 0;
}
.erp-content .procurement-page .procurement-table tbody td:first-child {
    font-weight: 650;
}
.erp-content .procurement-page .procurement-table tbody td p {
    margin-top: 4px;
    color: var(--ms-text-secondary);
    font-size: 10px;
    font-weight: 450;
}
@media (max-width: 1050px) {
    .erp-content .procurement-page .orders-panel-head {
        align-items: flex-start;
        flex-direction: column;
    }
    .erp-content .procurement-page .procurement-panel-head-actions {
        justify-content: flex-start;
        width: 100%;
    }
}
@media (max-width: 680px) {
    .erp-content .procurement-page .orders-panel-head {
        padding: 18px 16px;
    }
    .erp-content .procurement-page .procurement-primary-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 8px;
    }
    .erp-content .procurement-page .procurement-primary-actions .orders-count {
        grid-column: 1 / -1;
        justify-self: start;
    }
    .erp-content .procurement-page .procurement-create-action {
        min-height: 42px;
        padding: 0 9px;
        font-size: 10px;
    }
    .erp-content .procurement-page .procurement-create-primary {
        grid-column: 1 / -1;
    }
    .erp-content .procurement-page .procurement-tabs {
        gap: 5px;
        padding: 10px 12px;
    }
    .erp-content .procurement-page .procurement-tab {
        min-height: 39px;
        padding: 0 12px;
        font-size: 10px;
    }
    .erp-content .procurement-page .procurement-table {
        min-width: 680px;
    }
}


/* Keep primary procurement actions in the page-level hero, not inside the register. */
.erp-content .procurement-page .procurement-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 24px;
}
.erp-content .procurement-page .procurement-hero-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 10px;
    padding-bottom: 2px;
}
.erp-content .procurement-page .procurement-hero-actions .procurement-create-action {
    min-height: 44px;
    padding: 0 15px;
    font-size: 11px;
}
.erp-content .procurement-page .procurement-primary-actions {
    gap: 10px;
}
.erp-content .procurement-page .procurement-table td:last-child > div,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(38px, max-content));
    align-items: center;
    justify-content: end;
    justify-items: stretch;
    gap: 7px;
    width: max-content;
    max-width: 100%;
    margin-left: auto;
}
.erp-content .procurement-page .procurement-table td:last-child > div > button,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 38px;
    min-height: 36px;
    width: 100%;
    padding: 0 10px;
    border: 1px solid var(--ms-border);
    border-radius: 10px;
    background: var(--ms-surface);
    color: var(--ms-text-secondary);
    font-size: 10px;
    font-weight: 750;
    line-height: 1.2;
    white-space: nowrap;
}
.erp-content .procurement-page .procurement-table td:last-child > div > button:hover,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button:hover {
    border-color: color-mix(in srgb, var(--ms-primary) 38%, var(--ms-border));
    background: var(--ms-primary-soft);
    color: var(--ms-primary);
}
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button {
    width: 38px;
    height: 36px;
    padding: 0;
}
@media (max-width: 1100px) {
    .erp-content .procurement-page .procurement-hero {
        align-items: flex-start;
        flex-direction: column;
    }
    .erp-content .procurement-page .procurement-hero-actions {
        justify-content: flex-start;
        width: 100%;
    }
}
@media (max-width: 640px) {
    .erp-content .procurement-page .procurement-hero-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        width: 100%;
    }
    .erp-content .procurement-page .procurement-hero-actions .procurement-create-action {
        width: 100%;
        padding: 0 9px;
        font-size: 10px;
    }
    .erp-content .procurement-page .procurement-hero-actions .procurement-create-primary {
        grid-column: 1 / -1;
    }
}



/* ── Procurement register: refreshed premium data workspace ───────────── */
.erp-content .procurement-page .procurement-panel {
    border: 1px solid #e5ece9 !important;
    border-radius: 22px !important;
    background: #fff !important;
    box-shadow: 0 18px 48px rgba(16, 34, 28, .055), 0 2px 7px rgba(16, 34, 28, .025) !important;
}
.erp-content .procurement-page .orders-panel-head {
    padding: 25px 26px !important;
    background:
        radial-gradient(ellipse at 0% 0%, rgba(10, 165, 116, .10), transparent 46%),
        linear-gradient(120deg, #fbfefc 0%, #fff 72%) !important;
}
.erp-content .procurement-page .procurement-register-heading h2 {
    font-size: 21px !important;
    letter-spacing: -.045em !important;
}
.erp-content .procurement-page .orders-count {
    min-height: 37px;
    padding: 0 14px;
    border: 1px solid #e3ece8;
    border-radius: 12px;
    background: #f6faf8;
    color: #52675f;
    font-size: 11px;
    font-weight: 750;
}
.erp-content .procurement-page .procurement-export {
    min-height: 40px;
    border-radius: 11px;
}
.erp-content .procurement-page .procurement-toolbar {
    padding: 17px 24px !important;
    border-bottom: 1px solid #edf1ef !important;
    background: #fcfdfd !important;
}
.erp-content .procurement-page .orders-search,
.erp-content .procurement-page .orders-filter select {
    min-height: 46px;
    border-color: #e3eae7;
    border-radius: 13px;
    background: #fff;
}
.erp-content .procurement-page .procurement-tabs {
    gap: 6px !important;
    padding: 13px 20px !important;
    border-bottom: 1px solid #edf1ef !important;
    background: #f8fbf9 !important;
}
.erp-content .procurement-page .procurement-tab {
    min-height: 41px;
    padding: 0 14px;
    border: 1px solid transparent !important;
    border-radius: 11px;
    color: #64746e;
    font-size: 11px;
    font-weight: 750;
}
.erp-content .procurement-page .procurement-tab.active {
    border-color: #cfe9dd !important;
    background: #eaf7f1 !important;
    color: #07865f !important;
    box-shadow: 0 2px 5px rgba(7, 134, 95, .055), inset 0 1px 0 rgba(255,255,255,.9);
}
.erp-content .procurement-page .procurement-table-wrap {
    padding: 0 14px 14px;
    background: #f8faf9 !important;
}
.erp-content .procurement-page .procurement-table {
    border-collapse: separate !important;
    border-spacing: 0 7px !important;
    min-width: 790px;
}
.erp-content .procurement-page .procurement-table thead th {
    padding: 13px 15px !important;
    border: 0 !important;
    background: #f0f5f2 !important;
    color: #718078 !important;
    font-size: 9px !important;
    letter-spacing: .09em !important;
}
.erp-content .procurement-page .procurement-table thead th:first-child {
    border-radius: 10px 0 0 10px;
}
.erp-content .procurement-page .procurement-table thead th:last-child {
    border-radius: 0 10px 10px 0;
}
.erp-content .procurement-page .procurement-table tbody tr {
    background: #fff;
    filter: drop-shadow(0 1px 2px rgba(16, 34, 28, .035));
    transition: transform .16s ease, filter .16s ease;
}
.erp-content .procurement-page .procurement-table tbody tr:hover {
    transform: translateY(-1px);
    filter: drop-shadow(0 5px 10px rgba(16, 34, 28, .07));
}
.erp-content .procurement-page .procurement-table tbody td {
    padding: 15px 15px !important;
    border-top: 1px solid #edf1ef !important;
    border-bottom: 1px solid #edf1ef !important;
    background: #fff !important;
    color: #34463f;
    font-size: 12px;
}
.erp-content .procurement-page .procurement-table tbody td:first-child {
    border-left: 1px solid #edf1ef !important;
    border-radius: 12px 0 0 12px;
}
.erp-content .procurement-page .procurement-table tbody td:last-child {
    border-right: 1px solid #edf1ef !important;
    border-radius: 0 12px 12px 0;
}
.erp-content .procurement-page .procurement-table tbody tr:hover td {
    background: #fdfffe !important;
}
.erp-content .procurement-page .procurement-table tbody td strong,
.erp-content .procurement-page .procurement-table tbody td b {
    color: #1e3029;
    font-weight: 750;
}
.erp-content .procurement-page .procurement-table tbody td p {
    color: #84928c;
    font-size: 10px;
}

/* Statuses are compact semantic chips instead of unformatted text. */
.erp-content .procurement-page .procurement-status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 26px;
    padding: 4px 10px;
    border: 1px solid #e4ebe7;
    border-radius: 999px;
    background: #f4f7f5;
    color: #617169;
    font-size: 10px;
    font-weight: 800;
    line-height: 1.1;
    letter-spacing: .015em;
    text-transform: capitalize;
    white-space: nowrap;
}
.erp-content .procurement-page .procurement-status-badge[data-status="active"],
.erp-content .procurement-page .procurement-status-badge[data-status="approved"],
.erp-content .procurement-page .procurement-status-badge[data-status="paid"],
.erp-content .procurement-page .procurement-status-badge[data-status="received"],
.erp-content .procurement-page .procurement-status-badge[data-status="matched"] {
    border-color: #ccebdc;
    background: #eaf8f0;
    color: #08784f;
}
.erp-content .procurement-page .procurement-status-badge[data-status="submitted"],
.erp-content .procurement-page .procurement-status-badge[data-status="pending"],
.erp-content .procurement-page .procurement-status-badge[data-status="partially_received"],
.erp-content .procurement-page .procurement-status-badge[data-status="partially_paid"],
.erp-content .procurement-page .procurement-status-badge[data-status="unbilled"] {
    border-color: #f3e2bd;
    background: #fff7e8;
    color: #9a6410;
}
.erp-content .procurement-page .procurement-status-badge[data-status="rejected"],
.erp-content .procurement-page .procurement-status-badge[data-status="cancelled"],
.erp-content .procurement-page .procurement-status-badge[data-status="blocked"],
.erp-content .procurement-page .procurement-status-badge[data-status="over_invoiced"] {
    border-color: #f3d5d5;
    background: #fff0f0;
    color: #b43e43;
}
.erp-content .procurement-page .procurement-status-badge[data-status="draft"] {
    border-color: #dce4f2;
    background: #f1f5fb;
    color: #526b91;
}

/* Action controls: consistent grouped buttons, no uneven scattered actions. */
.erp-content .procurement-page .procurement-table td:last-child {
    min-width: 150px;
    text-align: right;
}
.erp-content .procurement-page .procurement-table td:last-child > div,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions {
    display: inline-flex !important;
    flex-direction: row;
    flex-wrap: wrap;
    align-items: center;
    justify-content: flex-end !important;
    justify-items: center;
    gap: 6px !important;
    width: auto !important;
    max-width: 100%;
    margin-left: auto;
    padding: 3px;
    border: 1px solid #edf1ef;
    border-radius: 12px;
    background: #f8faf9;
}
.erp-content .procurement-page .procurement-table td:last-child > div > button,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button {
    display: inline-flex !important;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-width: 36px;
    min-height: 34px;
    width: auto !important;
    padding: 0 11px !important;
    border: 1px solid transparent !important;
    border-radius: 9px !important;
    background: #fff !important;
    color: #52645c !important;
    box-shadow: 0 1px 2px rgba(16,34,28,.04);
    font-size: 10px !important;
    font-weight: 800 !important;
    line-height: 1.1;
    white-space: nowrap;
    transition: all .16s ease;
}
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button {
    width: 36px !important;
    min-width: 36px !important;
    height: 34px;
    padding: 0 !important;
}
.erp-content .procurement-page .procurement-table td:last-child > div > button:hover,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button:hover {
    transform: translateY(-1px);
    border-color: #cce9dc !important;
    background: #eaf8f1 !important;
    color: #07865f !important;
    box-shadow: 0 4px 9px rgba(7,134,95,.09);
}
.erp-content .procurement-page .procurement-table td:last-child > div > button:focus-visible,
.erp-content .procurement-page .procurement-table td:last-child .orders-row-actions > button:focus-visible {
    outline: 3px solid rgba(7,155,107,.18);
    outline-offset: 2px;
}
.erp-content .procurement-page .procurement-table td:last-child > div > button:disabled {
    opacity: .45;
    cursor: not-allowed;
    transform: none;
}
@media (max-width: 680px) {
    .erp-content .procurement-page .procurement-table-wrap { padding: 0 8px 10px; }
    .erp-content .procurement-page .orders-panel-head { padding: 18px 17px !important; }
    .erp-content .procurement-page .procurement-toolbar { padding: 13px 15px !important; }
}

/* Dialog system: polished neutral surfaces, clearer hierarchy and fixed actions. */
.procurement-modal-backdrop {
    background: rgba(10, 23, 19, .62) !important;
    backdrop-filter: blur(12px) saturate(115%) !important;
    -webkit-backdrop-filter: blur(12px) saturate(115%) !important;
}
.procurement-dialog,
.procurement-profile-dialog,
.procurement-preview-dialog {
    border: 1px solid #e4ece8 !important;
    border-radius: 23px !important;
    background: #fff !important;
    box-shadow: 0 36px 110px rgba(8, 24, 18, .32), 0 5px 18px rgba(8, 24, 18, .08) !important;
}
.procurement-dialog-head {
    position: sticky;
    top: 0;
    z-index: 3;
    min-height: 82px;
    margin: -1px -1px 0 !important;
    padding: 19px 24px !important;
    border-bottom: 1px solid #e9f0ec !important;
    border-radius: 22px 22px 0 0;
    background: linear-gradient(120deg, #effaf4 0%, #f8fcfa 48%, #fff 100%) !important;
}
.procurement-dialog-head h2 {
    color: #1d332a !important;
    font-size: 20px !important;
    font-weight: 800 !important;
    letter-spacing: -.035em;
}
.procurement-dialog > form {
    gap: 17px !important;
    padding: 21px 24px 0 !important;
}
.procurement-dialog > form label,
.procurement-dialog form label {
    display: block;
    color: #52645c !important;
    font-size: 11px !important;
    font-weight: 750 !important;
    line-height: 1.5;
}
.procurement-dialog form input:not([type=checkbox]):not([type=radio]),
.procurement-dialog form select,
.procurement-dialog form textarea {
    min-height: 43px;
    padding: 10px 12px !important;
    border: 1px solid #e0e9e4 !important;
    border-radius: 11px !important;
    background: #fff !important;
    color: #263b32 !important;
    font-size: 12px !important;
    box-shadow: 0 1px 2px rgba(20,45,34,.025) !important;
}
.procurement-dialog form textarea { min-height: 88px; }
.procurement-dialog form input:focus,
.procurement-dialog form select:focus,
.procurement-dialog form textarea:focus {
    border-color: #0a9b6c !important;
    outline: 0 !important;
    box-shadow: 0 0 0 3px rgba(10,155,108,.11) !important;
}
.procurement-dialog .rounded-xl.border,
.procurement-dialog .rounded-lg.border,
.procurement-dialog .rounded-2xl.border,
.procurement-dialog .border {
    border-color: #e6eeea !important;
}
.procurement-dialog .rounded-xl.border,
.procurement-dialog .rounded-lg.border,
.procurement-dialog .rounded-2xl.border {
    border-radius: 14px !important;
    background: #fbfdfc !important;
}
.procurement-dialog > form > div:last-child {
    position: sticky;
    bottom: 0;
    z-index: 2;
    margin: 0 -24px !important;
    padding: 14px 24px max(14px, env(safe-area-inset-bottom)) !important;
    border-top: 1px solid #e9f0ec !important;
    border-radius: 0 0 22px 22px;
    background: rgba(255,255,255,.96) !important;
    box-shadow: 0 -8px 20px rgba(18,42,31,.035) !important;
    backdrop-filter: blur(8px);
}
.procurement-dialog > form > div:last-child button,
.procurement-dialog-footer button {
    min-height: 41px !important;
    padding: 0 17px !important;
    border: 1px solid #dfe9e4 !important;
    border-radius: 11px !important;
    background: #fff !important;
    color: #3d5148 !important;
    font-size: 11px !important;
    font-weight: 800 !important;
}
.procurement-dialog > form > div:last-child button[type=submit],
.procurement-dialog > form > div:last-child button:not([type=button]) {
    border-color: #079b6b !important;
    background: linear-gradient(135deg, #0aa574, #07885f) !important;
    color: #fff !important;
    box-shadow: 0 6px 15px rgba(7,155,107,.16);
}
.procurement-profile-dialog > .space-y-6 {
    padding: 21px 24px 25px !important;
}
.procurement-profile-dialog .space-y-6 > div {
    border-color: #e6eeea !important;
    border-radius: 14px !important;
    background: #fbfdfc !important;
}
.procurement-preview-body { padding: 21px 24px !important; }
.procurement-preview-field {
    border-color: #e5ede9 !important;
    border-radius: 13px !important;
    background: #f9fcfa !important;
}
.procurement-preview-field strong { color: #263b32 !important; }
.procurement-dialog::-webkit-scrollbar,
.procurement-profile-dialog::-webkit-scrollbar { width: 8px; }
.procurement-dialog::-webkit-scrollbar-thumb,
.procurement-profile-dialog::-webkit-scrollbar-thumb {
    border: 2px solid #fff;
    border-radius: 20px;
    background: #cbd8d1;
}
@media (max-width: 700px) {
    .procurement-dialog-head { min-height: 70px; padding: 15px 17px !important; }
    .procurement-dialog > form { padding: 16px 17px 0 !important; }
    .procurement-dialog > form > div:last-child {
        margin: 0 -17px !important;
        padding: 12px 17px max(14px, env(safe-area-inset-bottom)) !important;
    }
    .procurement-profile-dialog > .space-y-6,
    .procurement-preview-body { padding: 16px 17px 20px !important; }
}

/* SweetAlert2: matching confirmation, validation and toast language. */
:global(.swal2-container .madina-procurement-dialog),
:global(.swal2-container .madina-procurement-toast) {
    border: 1px solid #e4ece8 !important;
    border-radius: 21px !important;
    background: #fff !important;
    box-shadow: 0 28px 85px rgba(9, 29, 20, .22) !important;
    font-family: inherit !important;
}
:global(.swal2-container .madina-procurement-dialog .swal2-title) {
    padding-top: 24px;
    color: #1d332a;
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -.035em;
}
:global(.swal2-container .madina-procurement-dialog .swal2-html-container),
:global(.swal2-container .madina-procurement-dialog .swal2-input-label) {
    color: #687970;
    font-size: 13px;
}
:global(.swal2-container .madina-procurement-dialog .swal2-input),
:global(.swal2-container .madina-procurement-dialog .swal2-textarea) {
    border: 1px solid #dfe9e4 !important;
    border-radius: 12px !important;
    box-shadow: none !important;
    font-size: 13px;
}
:global(.swal2-container .madina-procurement-dialog .swal2-input:focus),
:global(.swal2-container .madina-procurement-dialog .swal2-textarea:focus) {
    border-color: #079b6b !important;
    box-shadow: 0 0 0 3px rgba(7,155,107,.11) !important;
}
:global(.swal2-container .madina-procurement-confirm) {
    min-height: 40px;
    padding: 0 18px !important;
    border-radius: 11px !important;
    background: linear-gradient(135deg, #0aa574, #07885f) !important;
    box-shadow: 0 6px 15px rgba(7,155,107,.17) !important;
    font-size: 12px !important;
    font-weight: 800 !important;
}
:global(.swal2-container .madina-procurement-cancel) {
    min-height: 40px;
    padding: 0 18px !important;
    border: 1px solid #e1e9e5 !important;
    border-radius: 11px !important;
    background: #f7faf8 !important;
    color: #52645c !important;
    font-size: 12px !important;
    font-weight: 750 !important;
}
:global(.swal2-container .madina-procurement-toast) {
    border-radius: 15px !important;
}

</style>

