<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import Swal from 'sweetalert2';
import { Head } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';

interface Props {
    userName?: string;
    userEmail?: string;
    canManagePayments?: boolean;
}
interface GatewayConfig {
    provider: string;
    is_enabled: boolean;
    environment: 'sandbox' | 'live';
    has_store_id: boolean;
    masked_store_id: string | null;
    has_store_password: boolean;
    source: 'admin_managed' | 'environment_fallback';
    updated_at: string | null;
}
interface Location {
    id: number;
    name: string;
    access_level?: string;
}
interface CashAccount {
    id: number;
    code: string;
    name: string;
}
interface Order {
    id: number;
    order_number: string;
    customer_id: number | null;
    customer_name: string;
    grand_total: string;
    paid_amount: string;
    due_amount: string;
    location_id: number;
}
interface BankTransfer {
    id: number;
    order_number: string;
    customer_name: string;
    customer_phone: string | null;
    grand_total: string;
    payment_status: string;
    payment_details: {
        sender_account?: string;
        transaction_reference?: string;
        declared_amount?: string;
    };
    location?: string;
    created_at?: string;
}
interface SettlementAccount {
    id: number;
    code: string;
    name: string;
}
interface SettlementLocation {
    id: number;
    name: string;
    access_level: string;
}
interface Settlement {
    id: number;
    settlement_reference: string;
    settlement_date: string;
    gross_amount: string;
    fee_amount: string;
    refund_amount: string;
    net_amount: string;
    actual_bank_amount: string;
    bank_reference: string | null;
    source_file_name: string | null;
    status: 'draft' | 'reconciled' | 'voided';
    line_count: number;
    bank_account: SettlementAccount | null;
    fee_account: SettlementAccount | null;
    location: string | null;
    journal_entry: { id: number; entry_number: string; status: string } | null;
}
interface GatewayRefund {
    id: number;
    refund_reference: string;
    amount: string;
    remarks: string;
    status: string;
    provider_reference: string | null;
    resolution_type?: string | null;
    resolution_evidence?: string | null;
    resolved_at?: string | null;
    processed_at?: string | null;
}
interface GatewayAttempt {
    id: number;
    transaction_id: string;
    gateway_reference: string | null;
    amount: string;
    status: string;
    gateway_status?: string | null;
    financial_transaction_id?: number | null;
    order: {
        order_number: string;
        customer_name: string;
        payment_status: string;
    } | null;
    refunds: GatewayRefund[];
}
interface Payment {
    id: number;
    transaction_number: string;
    transaction_date: string;
    amount: string;
    allocated_amount: string;
    unallocated_amount: string;
    payment_method: string;
    reference?: string | null;
    description: string;
    customer?: { name: string } | null;
    cash_account?: CashAccount;
    location?: Location;
}
const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
    canManagePayments: false,
});
const loading = ref(false);
const saving = ref(false);
const error = ref('');
const success = ref('');

const paymentToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4600,
    timerProgressBar: true,
    customClass: { popup: 'ms-swal-toast' },
});
watch(success, (message) => {
    if (message) paymentToast.fire({ icon: 'success', title: message });
});
watch(error, (message) => {
    if (message) paymentToast.fire({ icon: 'error', title: message, timer: 6500 });
});
async function confirmPaymentAction(options: {
    title: string;
    text: string;
    confirmText?: string;
    destructive?: boolean;
    warning?: boolean;
}): Promise<boolean> {
    const result = await Swal.fire({
        title: options.title,
        text: options.text,
        icon: options.destructive ? 'warning' : options.warning ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: options.confirmText || 'Confirm',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        buttonsStyling: true,
        confirmButtonColor: options.destructive ? '#dc3939' : options.warning ? '#c58a22' : '#078765',
        cancelButtonColor: '#64748b',
        customClass: { popup: 'ms-swal-dialog' },
    });
    return result.isConfirmed;
}
async function requestPaymentText(options: {
    title: string;
    text: string;
    inputLabel: string;
    placeholder?: string;
    minLength: number;
}): Promise<string | null> {
    const result = await Swal.fire({
        title: options.title,
        text: options.text,
        input: 'textarea',
        inputLabel: options.inputLabel,
        inputPlaceholder: options.placeholder || '',
        inputAttributes: { maxlength: '1000', 'aria-label': options.inputLabel },
        inputValidator: (value) => {
            if (!value || value.trim().length < options.minLength) {
                return `Please enter at least ${options.minLength} characters.`;
            }
            return undefined;
        },
        showCancelButton: true,
        confirmButtonText: 'Continue',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
        focusCancel: true,
        confirmButtonColor: '#078765',
        customClass: { popup: 'ms-swal-dialog' },
    });
    return result.isConfirmed && typeof result.value === 'string' ? result.value.trim() : null;
}

const payments = ref<Payment[]>([]);
const bankTransfers = ref<BankTransfer[]>([]);
const gatewayAttempts = ref<GatewayAttempt[]>([]);
const gatewayConfig = ref<GatewayConfig | null>(null);
const gatewayConfigForm = reactive({
    is_enabled: false,
    environment: 'sandbox' as 'sandbox' | 'live',
    store_id: '',
    store_password: '',
});
const bankReceiveAccountId = ref('');
const locations = ref<Location[]>([]);
const cashAccounts = ref<CashAccount[]>([]);
const orders = ref<Order[]>([]);
const settlements = ref<Settlement[]>([]);
const settlementLocations = ref<SettlementLocation[]>([]);
const settlementBankAccounts = ref<SettlementAccount[]>([]);
const settlementFeeAccounts = ref<SettlementAccount[]>([]);
const settlementFile = ref<File | null>(null);
const settlementForm = reactive({
    settlement_reference: '',
    settlement_date: new Date().toISOString().slice(0, 10),
    location_id: '',
    bank_account_id: '',
    fee_account_id: '',
    actual_bank_amount: '',
    bank_reference: '',
    notes: '',
});
const search = ref('');
const filterLocation = ref('');
const showModal = ref(false);
const showRefundResolution = ref(false);
const showRefundRequest = ref(false);

const previousBodyOverflow = typeof document !== 'undefined' ? document.body.style.overflow : '';
watch([showModal, showRefundRequest, showRefundResolution], ([receiptOpen, refundOpen, resolutionOpen]) => {
    if (typeof document === 'undefined') return;
    document.body.style.overflow = receiptOpen || refundOpen || resolutionOpen ? 'hidden' : previousBodyOverflow;
}, { flush: 'sync' });
onBeforeUnmount(() => {
    if (typeof document !== 'undefined') document.body.style.overflow = previousBodyOverflow;
});

const selectedGatewayAttempt = ref<GatewayAttempt | null>(null);
const refundRequest = reactive({
    amount: '',
    remarks: '',
    idempotency_key: '',
});
const selectedGatewayRefund = ref<GatewayRefund | null>(null);
const refundResolution = reactive({
    outcome: 'failed',
    evidence: '',
    provider_reference: '',
});
const form = reactive({
    order_id: '',
    amount: '',
    payment_method: 'cash',
    cash_account_id: '',
    transaction_date: new Date().toISOString().slice(0, 10),
    reference: '',
    description: 'Customer payment received',
});
const selectedOrder = computed(
    () => orders.value.find((o) => String(o.id) === form.order_id) ?? null,
);
const money = (value: string | number) =>
    new Intl.NumberFormat('en-BD', {
        style: 'currency',
        currency: 'BDT',
    }).format(Number(value || 0));
const csrf = () =>
    decodeURIComponent(
        document.cookie
            .split('; ')
            .find((v) => v.startsWith('XSRF-TOKEN='))
            ?.split('=')[1] ?? '',
    );
async function api<T>(url: string, options: RequestInit = {}): Promise<T> {
    const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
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
        const validation = payload.errors
            ? Object.values(payload.errors).flat().join(' ')
            : '';
        throw new Error(validation || payload.message || 'Request failed.');
    }
    return payload as T;
}
async function load(): Promise<void> {
    loading.value = true;
    error.value = '';
    try {
        const query = new URLSearchParams();
        if (filterLocation.value)
            query.set('location_id', filterLocation.value);
        if (search.value.trim()) query.set('search', search.value.trim());
        const [list, options, bankQueue, settlementList, settlementOptions, gatewayList, gatewayConfigResponse] = await Promise.all([
            api<{ data: Payment[] }>(
                `/api/v1/backend/payments?${query.toString()}`,
            ),
            api<{
                data: {
                    locations: Location[];
                    cash_accounts: CashAccount[];
                    orders: Order[];
                };
            }>(
                `/api/v1/backend/payments/options${filterLocation.value ? `?location_id=${filterLocation.value}` : ''}`,
            ),
            api<{ data: BankTransfer[] }>(
                `/api/v1/backend/payments/storefront-bank-transfers${filterLocation.value ? `?location_id=${filterLocation.value}` : ''}`,
            ),
            api<{ data: Settlement[] }>(
                `/api/v1/backend/payments/sslcommerz-settlements${filterLocation.value ? `?location_id=${filterLocation.value}` : ''}`,
            ),
            api<{ data: { locations: SettlementLocation[]; bank_accounts: SettlementAccount[]; fee_accounts: SettlementAccount[] } }>(
                '/api/v1/backend/payments/sslcommerz-settlements/options',
            ),
            api<{ data: GatewayAttempt[]; meta: { current_page: number; last_page: number } }>(
                '/api/v1/backend/payments/storefront-gateway?per_page=100',
            ),
            api<{ data: GatewayConfig }>('/api/v1/backend/payments/gateway-config/sslcommerz'),
        ]);
        payments.value = list.data;
        bankTransfers.value = bankQueue.data;
        gatewayAttempts.value = gatewayList.data;
        gatewayConfig.value = gatewayConfigResponse.data;
        gatewayConfigForm.is_enabled = gatewayConfigResponse.data.is_enabled;
        gatewayConfigForm.environment = gatewayConfigResponse.data.environment;
        locations.value = options.data.locations;
        cashAccounts.value = options.data.cash_accounts;
        if (!bankReceiveAccountId.value && cashAccounts.value.length) bankReceiveAccountId.value = String(cashAccounts.value[0].id);
        orders.value = options.data.orders;
        settlements.value = settlementList.data;
        settlementLocations.value = settlementOptions.data.locations;
        settlementBankAccounts.value = settlementOptions.data.bank_accounts;
        settlementFeeAccounts.value = settlementOptions.data.fee_accounts;
        if (!settlementForm.location_id && settlementLocations.value.length) {
            settlementForm.location_id = String(settlementLocations.value[0].id);
        }
        if (!settlementForm.bank_account_id && settlementBankAccounts.value.length) {
            settlementForm.bank_account_id = String(settlementBankAccounts.value[0].id);
        }
        if (!settlementForm.fee_account_id && settlementFeeAccounts.value.length) {
            settlementForm.fee_account_id = String(settlementFeeAccounts.value[0].id);
        }
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to load payments.';
    } finally {
        loading.value = false;
    }
}
function openReceipt(): void {
    Object.assign(form, {
        order_id: '',
        amount: '',
        payment_method: 'cash',
        cash_account_id: cashAccounts.value[0]
            ? String(cashAccounts.value[0].id)
            : '',
        transaction_date: new Date().toISOString().slice(0, 10),
        reference: '',
        description: 'Customer payment received',
    });
    showModal.value = true;
}
async function saveReceipt(): Promise<void> {
    if (!selectedOrder.value) {
        error.value = 'Select a sales order first.';
        return;
    }
    if (Number(form.amount) <= 0) {
        error.value = 'Enter a payment amount greater than zero.';
        return;
    }
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        const idempotencyKey = `PAY-${crypto.randomUUID()}`;
        const receipt = await api<{ data: { id: number } }>(
            '/api/v1/backend/payments/receipts',
            {
                method: 'POST',
                body: JSON.stringify({
                    idempotency_key: idempotencyKey,
                    transaction_date: form.transaction_date,
                    amount: form.amount,
                    payment_method: form.payment_method,
                    cash_account_id: Number(form.cash_account_id),
                    customer_id: selectedOrder.value.customer_id,
                    reference: form.reference || null,
                    description: form.description,
                    location_id: selectedOrder.value.location_id,
                }),
            },
        );
        const allocationAmount = Math.min(
            Number(form.amount),
            Number(selectedOrder.value.due_amount),
        );
        if (allocationAmount > 0) {
            await api(
                `/api/v1/backend/payments/${receipt.data.id}/allocations`,
                {
                    method: 'POST',
                    body: JSON.stringify({
                        sales_order_id: selectedOrder.value.id,
                        amount: allocationAmount.toFixed(2),
                    }),
                },
            );
        }
        showModal.value = false;
        success.value =
            allocationAmount < Number(form.amount)
                ? 'Payment recorded. The excess remains as an unallocated customer advance.'
                : 'Payment recorded and allocated to the selected sales order.';
        await load();
    } catch (e) {
        error.value =
            e instanceof Error ? e.message : 'Unable to record payment.';
    } finally {
        saving.value = false;
    }
}
async function approveBankTransfer(order: BankTransfer): Promise<void> {
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-bank-transfers/${order.id}/approve`, { method: 'POST', body: JSON.stringify({}) });
        success.value = `Bank transfer for ${order.order_number} approved. Verify the bank statement, then mark it received.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to approve bank transfer.';
    }
}
async function receiveBankTransfer(order: BankTransfer): Promise<void> {
    if (!cashAccounts.value.length) {
        error.value = 'Create or activate a bank/cash financial account before receiving this payment.';
        return;
    }
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-bank-transfers/${order.id}/receive`, {
            method: 'POST',
            body: JSON.stringify({ cash_account_id: Number(bankReceiveAccountId.value), transaction_date: new Date().toISOString().slice(0, 10) }),
        });
        success.value = `Payment received and order ${order.order_number} confirmed.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to receive bank transfer.';
    }
}
async function saveGatewayConfig(): Promise<void> {
    if (!props.canManagePayments) return;
    if (gatewayConfigForm.is_enabled && gatewayConfigForm.environment === 'live') {
        if (!(await confirmPaymentAction({ title: 'Enable live checkout?', text: 'Real customer payments will be processed. Confirm that merchant approval and sandbox testing are complete.', confirmText: 'Enable live checkout', warning: true }))) return;
    }
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        const response = await api<{ message: string; data: GatewayConfig }>(
            '/api/v1/backend/payments/gateway-config/sslcommerz',
            {
                method: 'PUT',
                body: JSON.stringify({
                    is_enabled: gatewayConfigForm.is_enabled,
                    environment: gatewayConfigForm.environment,
                    store_id: gatewayConfigForm.store_id.trim() || null,
                    store_password: gatewayConfigForm.store_password || null,
                }),
            },
        );
        gatewayConfig.value = response.data;
        gatewayConfigForm.store_id = '';
        gatewayConfigForm.store_password = '';
        success.value = response.message;
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to save SSLCommerz configuration.';
    } finally {
        saving.value = false;
    }
}
async function approveGatewayRisk(attempt: GatewayAttempt): Promise<void> {
    if (!attempt.financial_transaction_id) return;
    if (!(await confirmPaymentAction({ title: 'Approve payment risk review?', text: `Approve the verified SSLCommerz risk review for ${attempt.transaction_id}? The payment receipt is already posted.`, confirmText: 'Approve review' }))) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-gateway/${attempt.id}/approve-risk`, {
            method: 'POST',
            body: JSON.stringify({}),
        });
        success.value = `Risk review for ${attempt.transaction_id} approved.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to approve payment risk review.';
    } finally {
        saving.value = false;
    }
}
async function refreshGatewayAttempt(attempt: GatewayAttempt): Promise<void> {
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-gateway/${attempt.id}/refresh`, {
            method: 'POST',
            body: JSON.stringify({}),
        });
        success.value = `Payment ${attempt.transaction_id} checked against SSLCommerz.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to refresh payment status.';
    } finally {
        saving.value = false;
    }
}
async function resolveGatewayAttempt(attempt: GatewayAttempt): Promise<void> {
    const evidence = await requestPaymentText({
        title: 'Reconcile failed payment',
        text: 'Enter the SSLCommerz merchant-portal evidence confirming that this payment was not processed.',
        inputLabel: 'Merchant portal evidence (minimum 12 characters)',
        placeholder: 'Record the verified provider status and reference…',
        minLength: 12,
    });
    if (!evidence) return;
    if (!(await confirmPaymentAction({ title: 'Mark payment as failed?', text: `Mark ${attempt.transaction_id} as failed after checking SSLCommerz and recording this evidence?`, confirmText: 'Confirm failed status', destructive: true }))) return;

    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-gateway/${attempt.id}/resolve`, {
            method: 'POST',
            body: JSON.stringify({ evidence: evidence.trim() }),
        });
        success.value = `Payment ${attempt.transaction_id} was manually reconciled as failed.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to reconcile payment.';
    } finally {
        saving.value = false;
    }
}
function canRequestRefund(attempt: GatewayAttempt): boolean {
    return Boolean(attempt.gateway_reference)
        && ['verified', 'manual_review', 'partially_refunded'].includes(attempt.status)
        && !attempt.refunds.some((refund) =>
            ['initiating', 'pending', 'manual_review'].includes(refund.status),
        );
}
async function refreshGatewayRefund(refund: GatewayRefund): Promise<void> {
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-gateway/refunds/${refund.id}/refresh`, {
            method: 'POST',
            body: JSON.stringify({}),
        });
        success.value = `Refund ${refund.refund_reference} status refreshed.`;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to refresh the refund status.';
    } finally {
        saving.value = false;
    }
}
function openRefundRequest(attempt: GatewayAttempt): void {
    selectedGatewayAttempt.value = attempt;
    Object.assign(refundRequest, {
        amount: '',
        remarks: '',
        // Keep this key unchanged while the form remains open. If the browser
        // loses the response, retrying the same form replays the same request.
        idempotency_key: `REFUND-${crypto.randomUUID()}`,
    });
    showRefundRequest.value = true;
}
async function submitRefundRequest(): Promise<void> {
    if (!selectedGatewayAttempt.value) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        const result = await api<{ message: string; data: GatewayRefund }>(
            `/api/v1/backend/payments/storefront-gateway/${selectedGatewayAttempt.value.id}/refunds`,
            {
                method: 'POST',
                body: JSON.stringify({
                    amount: refundRequest.amount,
                    remarks: refundRequest.remarks,
                    idempotency_key: refundRequest.idempotency_key,
                }),
            },
        );
        success.value = result.message;
        showRefundRequest.value = false;
        selectedGatewayAttempt.value = null;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to submit the refund request.';
    } finally {
        saving.value = false;
    }
}
function openRefundResolution(refund: GatewayRefund): void {
    selectedGatewayRefund.value = refund;
    Object.assign(refundResolution, {
        outcome: 'failed',
        evidence: '',
        provider_reference: refund.provider_reference || '',
    });
    showRefundResolution.value = true;
}
async function submitRefundResolution(): Promise<void> {
    if (!selectedGatewayRefund.value) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        await api(`/api/v1/backend/payments/storefront-gateway/refunds/${selectedGatewayRefund.value.id}/resolve`, {
            method: 'POST',
            body: JSON.stringify({
                outcome: refundResolution.outcome,
                evidence: refundResolution.evidence,
                provider_reference: refundResolution.outcome === 'refunded'
                    ? refundResolution.provider_reference
                    : null,
            }),
        });
        success.value = `Refund ${selectedGatewayRefund.value.refund_reference} manually reconciled as ${refundResolution.outcome}.`;
        showRefundResolution.value = false;
        selectedGatewayRefund.value = null;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to reconcile the refund.';
    } finally {
        saving.value = false;
    }
}
function onSettlementFileChange(event: Event): void {
    const target = event.target as HTMLInputElement;
    settlementFile.value = target.files?.[0] ?? null;
}
async function importSettlement(): Promise<void> {
    if (!settlementFile.value) {
        error.value = 'Select the SSLCommerz settlement CSV file first.';
        return;
    }
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        const body = new FormData();
        body.append('file', settlementFile.value);
        body.append('settlement_reference', settlementForm.settlement_reference);
        body.append('settlement_date', settlementForm.settlement_date);
        body.append('location_id', settlementForm.location_id);
        body.append('bank_account_id', settlementForm.bank_account_id);
        if (settlementForm.fee_account_id) body.append('fee_account_id', settlementForm.fee_account_id);
        body.append('actual_bank_amount', settlementForm.actual_bank_amount);
        if (settlementForm.bank_reference) body.append('bank_reference', settlementForm.bank_reference);
        if (settlementForm.notes) body.append('notes', settlementForm.notes);
        const response = await fetch('/api/v1/backend/payments/sslcommerz-settlements', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrf(),
            },
            body,
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            const validation = payload.errors ? Object.values(payload.errors).flat().join(' ') : '';
            throw new Error(validation || payload.message || 'Unable to import settlement statement.');
        }
        settlementFile.value = null;
        const fileInput = document.getElementById('sslcommerz-settlement-file') as HTMLInputElement | null;
        if (fileInput) fileInput.value = '';
        settlementForm.settlement_reference = '';
        settlementForm.actual_bank_amount = '';
        settlementForm.bank_reference = '';
        settlementForm.notes = '';
        success.value = payload.message || 'Settlement statement imported as draft.';
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to import settlement statement.';
    } finally {
        saving.value = false;
    }
}
async function voidSettlement(settlement: Settlement): Promise<void> {
    if (settlement.status !== 'draft') return;
    const reason = await requestPaymentText({
        title: 'Discard draft settlement',
        text: `Provide a reason for discarding ${settlement.settlement_reference}. No ledger entry has been posted.`,
        inputLabel: 'Reason (minimum 5 characters)',
        placeholder: 'Enter the reason for discarding this draft…',
        minLength: 5,
    });
    if (!reason) return;
    if (!(await confirmPaymentAction({ title: 'Discard this settlement draft?', text: `Discard draft ${settlement.settlement_reference}? No ledger entry has been posted.`, confirmText: 'Discard draft', destructive: true }))) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        const result = await api<{ message: string }>(
            `/api/v1/backend/payments/sslcommerz-settlements/${settlement.id}/void`,
            { method: 'POST', body: JSON.stringify({ reason: reason.trim() }) },
        );
        success.value = result.message;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to discard settlement draft.';
    } finally {
        saving.value = false;
    }
}
async function reconcileSettlement(settlement: Settlement): Promise<void> {
    if (settlement.status !== 'draft') return;
    if (!(await confirmPaymentAction({ title: 'Reconcile settlement?', text: `Reconcile ${settlement.settlement_reference} and post its journal entry to the general ledger? This action cannot be undone.`, confirmText: 'Reconcile settlement', warning: true }))) return;
    saving.value = true;
    error.value = '';
    success.value = '';
    try {
        const result = await api<{ message: string }>(
            `/api/v1/backend/payments/sslcommerz-settlements/${settlement.id}/reconcile`,
            { method: 'POST', body: JSON.stringify({}) },
        );
        success.value = result.message;
        await load();
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Unable to reconcile settlement.';
    } finally {
        saving.value = false;
    }
}
const settlementDifference = (settlement: Settlement) =>
    Number(settlement.actual_bank_amount) - Number(settlement.net_amount);
const filteredPayments = computed(() => payments.value);
onMounted(load);
</script>

<template>
    <Head title="Payments" />
    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="payments-page payments-enterprise-page order-master-page">
            <header class="payments-hero payments-enterprise-hero">
                <div class="erp-page-heading payments-heading-block">
                    <nav class="payments-breadcrumb payments-enterprise-breadcrumb" aria-label="Breadcrumb">
                        <a href="/backend/dashboard">Workspace</a><Icon name="chevron-right" :size="13" /><strong>Payments</strong>
                    </nav>
                    <div class="payments-title-line payments-enterprise-title">
                        <span class="payments-title-icon"><Icon name="payments" :size="23" /></span>
                        <div>
                            <p
                                class="text-xs font-semibold tracking-[0.2em] text-emerald-600 uppercase"
                            >
                                RECEIVABLES WORKSPACE
                            </p>
                            <h1>Payments</h1>
                            <p class="text-sm text-slate-500">
                                Receive customer payments, allocate them to
                                sales orders and track outstanding advances.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="payments-header-actions payments-enterprise-actions">
                    <button
                        class="payments-button payments-button-secondary"
                        @click="load"
                    >
                        <Icon name="refresh-cw" :size="16" />
                        Refresh
                    </button>
                    <button
                        class="payments-button payments-button-primary"
                        @click="openReceipt"
                    >
                        <Icon name="plus" :size="17" />
                        Receive payment
                    </button>
                </div>
            </header>

            <div class="payments-metrics-grid">
                <div class="payments-metric-card">
                    <div class="payments-metric-top"><p>Payment records</p><span class="payments-metric-icon icon-blue"><Icon name="receipt" :size="19" /></span></div>
                    <p class="payments-metric-value">
                        {{ filteredPayments.length }}
                    </p>
                </div>
                <div class="payments-metric-card">
                    <div class="payments-metric-top"><p>Received amount</p><span class="payments-metric-icon icon-green"><Icon name="credit-card" :size="19" /></span></div>
                    <p class="payments-metric-value">
                        {{
                            money(
                                payments.reduce(
                                    (sum, p) => sum + Number(p.amount),
                                    0,
                                ),
                            )
                        }}
                    </p>
                </div>
                <div class="payments-metric-card">
                    <div class="payments-metric-top"><p>Unallocated advances</p><span class="payments-metric-icon icon-amber"><Icon name="wallet" :size="19" /></span></div>
                    <p class="payments-metric-value">
                        {{
                            money(
                                payments.reduce(
                                    (sum, p) =>
                                        sum + Number(p.unallocated_amount),
                                    0,
                                ),
                            )
                        }}
                    </p>
                </div>
            </div>

            <section class="payments-panel payments-gateway-panel">
                <div class="payments-panel-heading">
                    <div class="payments-section-heading"><span class="payments-section-icon icon-gateway"><Icon name="credit-card" :size="19" /></span><h2>SSLCommerz gateway configuration</h2></div>
                    <p class="mt-1 text-xs text-slate-600">Merchant credentials are encrypted at rest. The password is never displayed again or returned by the API.</p>
                </div>
                <div v-if="gatewayConfig" class="grid gap-4 p-4 lg:grid-cols-[1fr_1fr]">
                    <div class="space-y-2 text-sm">
                        <p><span class="text-slate-500">Configuration source:</span> <strong class="text-slate-800">{{ gatewayConfig.source === 'admin_managed' ? 'Admin managed' : 'Environment fallback' }}</strong></p>
                        <p><span class="text-slate-500">Saved Store ID:</span> <strong class="font-mono text-slate-800">{{ gatewayConfig.masked_store_id || 'Not configured' }}</strong></p>
                        <p><span class="text-slate-500">Store password:</span> <strong class="text-slate-800">{{ gatewayConfig.has_store_password ? 'Saved (hidden)' : 'Not configured' }}</strong></p>
                        <p><span class="text-slate-500">Gateway status:</span> <strong :class="gatewayConfig.is_enabled ? 'text-emerald-700' : 'text-rose-700'">{{ gatewayConfig.is_enabled ? 'Enabled' : 'Disabled' }}</strong></p>
                        <p class="text-xs text-slate-500">Live mode should only be enabled after successful sandbox verification and confirmation that the merchant account is approved.</p>
                    </div>
                    <form v-if="props.canManagePayments" class="grid gap-3" @submit.prevent="saveGatewayConfig">
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input v-model="gatewayConfigForm.is_enabled" type="checkbox" class="rounded border-slate-300" />
                            Enable SSLCommerz checkout
                        </label>
                        <label class="grid gap-1 text-xs font-semibold text-slate-600">
                            Environment
                            <select v-model="gatewayConfigForm.environment" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal">
                                <option value="sandbox">Sandbox</option>
                                <option value="live">Live</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs font-semibold text-slate-600">
                            Store ID
                            <input v-model="gatewayConfigForm.store_id" maxlength="120" autocomplete="off" placeholder="Leave blank to keep the saved Store ID" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                        </label>
                        <label class="grid gap-1 text-xs font-semibold text-slate-600">
                            Store Password
                            <input v-model="gatewayConfigForm.store_password" type="password" maxlength="255" autocomplete="new-password" placeholder="Leave blank to keep the saved password" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                        </label>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="saving" class="rounded-lg bg-violet-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-800 disabled:opacity-50">{{ saving ? 'Saving…' : 'Save gateway settings' }}</button>
                        </div>
                    </form>
                    <p v-else class="text-xs text-slate-500">You have view-only access. Ask a user with Payments Update permission to change gateway settings.</p>
                </div>
                <div v-else class="p-4 text-sm text-slate-500">Gateway configuration is unavailable.</div>
            </section>

            <section class="payments-panel payments-monitoring-panel">
                <div class="payments-panel-heading">
                    <div class="payments-section-heading"><span class="payments-section-icon icon-monitoring"><Icon name="activity" :size="19" /></span><h2>SSLCommerz payment & refund monitoring</h2></div>
                    <p class="mt-1 text-xs text-slate-600">Unresolved refunds keep their amount reserved. For an ambiguous request, check the SSLCommerz merchant portal before manually resolving it.</p>
                </div>
                <div v-if="!gatewayAttempts.length" class="p-6 text-center text-sm text-slate-500">
                    No SSLCommerz payment attempts are available in your assigned locations.
                </div>
                <div v-else class="divide-y divide-slate-100">
                    <article v-for="attempt in gatewayAttempts" :key="attempt.id" class="p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-slate-900">{{ attempt.order?.order_number || attempt.transaction_id }}</p>
                                <p class="mt-1 text-xs text-slate-500">{{ attempt.order?.customer_name || 'Customer' }} · {{ attempt.transaction_id }}</p>
                                <p class="mt-1 text-xs text-slate-500">Gateway ref: {{ attempt.gateway_reference || 'Not available' }} · Payment: {{ money(attempt.amount) }}</p>
                                <p v-if="attempt.gateway_status" class="mt-1 text-xs text-slate-500">Provider status: {{ attempt.gateway_status.replaceAll('_', ' ') }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">{{ attempt.status.replaceAll('_', ' ') }}</span>
                                <button v-if="props.canManagePayments && attempt.status === 'manual_review' && attempt.financial_transaction_id" :disabled="saving" class="rounded-lg border border-emerald-300 bg-white px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 disabled:opacity-50" @click="approveGatewayRisk(attempt)">Approve risk review</button>
                                <button v-if="props.canManagePayments && ['initiating', 'pending', 'manual_review'].includes(attempt.status)" :disabled="saving" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-50" @click="refreshGatewayAttempt(attempt)">Refresh payment</button>
                                <button v-if="props.canManagePayments && !attempt.financial_transaction_id && ['initiating', 'pending', 'manual_review'].includes(attempt.status)" :disabled="saving" class="rounded-lg border border-amber-300 bg-white px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-50 disabled:opacity-50" @click="resolveGatewayAttempt(attempt)">Resolve failed</button>
                                <button v-if="canRequestRefund(attempt)" :disabled="saving" class="rounded-lg border border-emerald-300 bg-white px-3 py-2 text-xs font-semibold text-emerald-800 hover:bg-emerald-50 disabled:opacity-50" @click="openRefundRequest(attempt)">Request refund</button>
                            </div>
                        </div>
                        <div v-if="attempt.refunds.length" class="mt-3 space-y-2">
                            <div v-for="refund in attempt.refunds" :key="refund.id" class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <strong class="text-sm text-slate-800">{{ money(refund.amount) }}</strong>
                                        <span :class="refund.status === 'refunded' ? 'rounded-full bg-emerald-100 px-2 py-1 text-[10px] font-bold text-emerald-700' : refund.status === 'failed' ? 'rounded-full bg-slate-200 px-2 py-1 text-[10px] font-bold text-slate-700' : 'rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold text-amber-800'">{{ refund.status.replaceAll('_', ' ') }}</span>
                                    </div>
                                    <p class="mt-1 break-all text-xs text-slate-500">{{ refund.refund_reference }} · {{ refund.remarks }}</p>
                                    <p v-if="refund.provider_reference" class="mt-1 break-all text-xs text-slate-500">Provider ref: {{ refund.provider_reference }}</p>
                                    <p v-if="refund.resolution_evidence" class="mt-1 text-xs text-slate-600">Resolution evidence: {{ refund.resolution_evidence }}</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button v-if="refund.provider_reference && ['pending', 'manual_review'].includes(refund.status)" :disabled="saving" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-50" @click="refreshGatewayRefund(refund)">Refresh status</button>
                                    <button v-if="['initiating', 'pending', 'manual_review'].includes(refund.status)" :disabled="saving" class="rounded-lg bg-amber-700 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-800 disabled:opacity-50" @click="openRefundResolution(refund)">Resolve manually</button>
                                </div>
                            </div>
                        </div>
                        <p v-else class="mt-3 text-xs text-slate-500">No refund requests for this payment.</p>
                    </article>
                </div>
            </section>

            <section class="payments-panel payments-settlement-panel">
                <div class="payments-panel-heading">
                    <div class="payments-section-heading"><span class="payments-section-icon icon-settlement"><Icon name="file-text" :size="19" /></span><h2>SSLCommerz settlement reconciliation</h2></div>
                    <p class="mt-1 text-xs text-slate-600">Import the merchant settlement statement, compare its net bank credit, then post one balanced journal to clear account 1030.</p>
                </div>
                <form class="grid gap-3 border-b border-slate-100 p-4 md:grid-cols-3" @submit.prevent="importSettlement">
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Settlement reference
                        <input v-model="settlementForm.settlement_reference" required maxlength="100" placeholder="e.g. SSL-SETTLE-20261209" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Settlement date
                        <input v-model="settlementForm.settlement_date" type="date" required class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Operational location
                        <select v-model="settlementForm.location_id" required class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal">
                            <option value="" disabled>Select location</option>
                            <option v-for="location in settlementLocations" :key="location.id" :value="String(location.id)">{{ location.name }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Bank account receiving settlement
                        <select v-model="settlementForm.bank_account_id" required class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal">
                            <option value="" disabled>Select bank account</option>
                            <option v-for="account in settlementBankAccounts" :key="account.id" :value="String(account.id)">{{ account.code }} · {{ account.name }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Gateway fee expense account
                        <select v-model="settlementForm.fee_account_id" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal">
                            <option value="">Select if fees are charged</option>
                            <option v-for="account in settlementFeeAccounts" :key="account.id" :value="String(account.id)">{{ account.code }} · {{ account.name }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Actual bank credit (BDT)
                        <input v-model="settlementForm.actual_bank_amount" required inputmode="decimal" placeholder="e.g. 975.00" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600">
                        Bank statement reference (optional)
                        <input v-model="settlementForm.bank_reference" maxlength="120" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600 md:col-span-2">
                        Settlement CSV file
                        <input id="sslcommerz-settlement-file" type="file" accept=".csv,text/csv" required class="min-h-10 rounded-lg border border-slate-200 px-3 py-2 text-sm font-normal" @change="onSettlementFileChange" />
                    </label>
                    <label class="grid gap-1 text-xs font-semibold text-slate-600 md:col-span-3">
                        Notes (optional)
                        <input v-model="settlementForm.notes" maxlength="2000" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                    </label>
                    <div class="flex flex-wrap items-center justify-between gap-3 md:col-span-3">
                        <p class="max-w-3xl text-xs leading-5 text-slate-500">CSV columns: type, reference, gross_amount, fee_amount, refund_amount, net_amount. Use type payment with the SSLCommerz transaction ID, or refund with the MADINA refund reference. Import creates a draft only; no ledger posting occurs until you reconcile.</p>
                        <button type="submit" :disabled="saving || !settlementLocations.length || !settlementBankAccounts.length" class="rounded-lg bg-sky-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-sky-800 disabled:opacity-50">{{ saving ? 'Importing…' : 'Import settlement CSV' }}</button>
                    </div>
                </form>
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-4 py-3">Settlement</th>
                                <th class="px-4 py-3">Location / bank</th>
                                <th class="px-4 py-3 text-right">Gross</th>
                                <th class="px-4 py-3 text-right">Fees</th>
                                <th class="px-4 py-3 text-right">Refunds</th>
                                <th class="px-4 py-3 text-right">Expected net</th>
                                <th class="px-4 py-3 text-right">Actual bank</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr v-for="settlement in settlements" :key="settlement.id">
                                <td class="px-4 py-3">
                                    <strong class="text-slate-800">{{ settlement.settlement_reference }}</strong>
                                    <p class="mt-1 text-xs text-slate-500">{{ settlement.settlement_date }} · {{ settlement.line_count }} rows</p>
                                    <p v-if="settlement.journal_entry" class="mt-1 text-xs text-emerald-700">{{ settlement.journal_entry.entry_number }}</p>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-600">{{ settlement.location || '—' }}<p>{{ settlement.bank_account?.name || '—' }}</p></td>
                                <td class="px-4 py-3 text-right">{{ money(settlement.gross_amount) }}</td>
                                <td class="px-4 py-3 text-right">{{ money(settlement.fee_amount) }}</td>
                                <td class="px-4 py-3 text-right">{{ money(settlement.refund_amount) }}</td>
                                <td class="px-4 py-3 text-right font-semibold">{{ money(settlement.net_amount) }}</td>
                                <td class="px-4 py-3 text-right">
                                    {{ money(settlement.actual_bank_amount) }}
                                    <p v-if="Math.abs(settlementDifference(settlement)) >= 0.005" class="text-xs font-semibold text-rose-600">Difference: {{ money(settlementDifference(settlement)) }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <span :class="settlement.status === 'reconciled' ? 'rounded-full bg-emerald-100 px-2 py-1 text-xs font-semibold text-emerald-700' : settlement.status === 'voided' ? 'rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-600' : 'rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-700'">{{ settlement.status }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div v-if="settlement.status === 'draft'" class="flex flex-wrap gap-2">
                                        <button :disabled="saving" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-800 disabled:opacity-50" @click="reconcileSettlement(settlement)">Reconcile & post</button>
                                        <button :disabled="saving" class="rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-50" @click="voidSettlement(settlement)">Discard draft</button>
                                    </div>
                                    <span v-else-if="settlement.status === 'reconciled'" class="text-xs text-slate-500">Posted</span>
                                    <span v-else class="text-xs text-slate-500">Discarded</span>
                                </td>
                            </tr>
                            <tr v-if="!settlements.length">
                                <td colspan="9" class="p-6 text-center text-sm text-slate-500">No SSLCommerz settlement statements imported yet.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="payments-panel payments-gateway-details-panel">
                <div class="payments-panel-heading">
                    <h2 class="font-semibold text-slate-900">SSLCommerz gateway configuration</h2>
                    <p class="mt-1 text-xs text-slate-600">Merchant credentials are encrypted at rest. The password is never displayed again or returned by the API.</p>
                </div>
                <div v-if="gatewayConfig" class="grid gap-4 p-4 lg:grid-cols-[1fr_1fr]">
                    <div class="space-y-2 text-sm">
                        <p><span class="text-slate-500">Configuration source:</span> <strong class="text-slate-800">{{ gatewayConfig.source === 'admin_managed' ? 'Admin managed' : 'Environment fallback' }}</strong></p>
                        <p><span class="text-slate-500">Saved Store ID:</span> <strong class="font-mono text-slate-800">{{ gatewayConfig.masked_store_id || 'Not configured' }}</strong></p>
                        <p><span class="text-slate-500">Store password:</span> <strong class="text-slate-800">{{ gatewayConfig.has_store_password ? 'Saved (hidden)' : 'Not configured' }}</strong></p>
                        <p><span class="text-slate-500">Gateway status:</span> <strong :class="gatewayConfig.is_enabled ? 'text-emerald-700' : 'text-rose-700'">{{ gatewayConfig.is_enabled ? 'Enabled' : 'Disabled' }}</strong></p>
                        <p class="text-xs text-slate-500">Live mode should only be enabled after successful sandbox verification and confirmation that the merchant account is approved.</p>
                    </div>
                    <form v-if="props.canManagePayments" class="grid gap-3" @submit.prevent="saveGatewayConfig">
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input v-model="gatewayConfigForm.is_enabled" type="checkbox" class="rounded border-slate-300" />
                            Enable SSLCommerz checkout
                        </label>
                        <label class="grid gap-1 text-xs font-semibold text-slate-600">
                            Environment
                            <select v-model="gatewayConfigForm.environment" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal">
                                <option value="sandbox">Sandbox</option>
                                <option value="live">Live</option>
                            </select>
                        </label>
                        <label class="grid gap-1 text-xs font-semibold text-slate-600">
                            Store ID
                            <input v-model="gatewayConfigForm.store_id" maxlength="120" autocomplete="off" placeholder="Leave blank to keep the saved Store ID" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                        </label>
                        <label class="grid gap-1 text-xs font-semibold text-slate-600">
                            Store Password
                            <input v-model="gatewayConfigForm.store_password" type="password" maxlength="255" autocomplete="new-password" placeholder="Leave blank to keep the saved password" class="min-h-10 rounded-lg border border-slate-200 px-3 text-sm font-normal" />
                        </label>
                        <div class="flex justify-end">
                            <button type="submit" :disabled="saving" class="rounded-lg bg-violet-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-violet-800 disabled:opacity-50">{{ saving ? 'Saving…' : 'Save gateway settings' }}</button>
                        </div>
                    </form>
                    <p v-else class="text-xs text-slate-500">You have view-only access. Ask a user with Payments Update permission to change gateway settings.</p>
                </div>
                <div v-else class="p-4 text-sm text-slate-500">Gateway configuration is unavailable.</div>
            </section>

            <section class="payments-panel payments-bank-transfer-panel">
                <div class="payments-panel-heading">
                    <div class="payments-section-heading"><span class="payments-section-icon icon-bank"><Icon name="wallet" :size="19" /></span><h2>Legacy bank transfer records</h2></div>
                    <p class="mt-1 text-xs text-slate-600">Historical orders only. New Storefront checkout no longer accepts bank transfer; retain this queue to finish reviewing any older records.</p>
                </div>
                <div class="flex flex-col gap-2 border-b border-slate-100 bg-slate-50 p-4 sm:flex-row sm:items-center">
                    <label class="text-xs font-semibold text-slate-600" for="bank-receive-account">Bank/cash account receiving funds</label>
                    <select id="bank-receive-account" v-model="bankReceiveAccountId" class="min-h-10 rounded-lg border border-slate-200 bg-white px-3 text-sm sm:min-w-64">
                        <option value="" disabled>Select financial account</option>
                        <option v-for="account in cashAccounts" :key="account.id" :value="String(account.id)">{{ account.code }} · {{ account.name }}</option>
                    </select>
                </div>
                <div v-if="!bankTransfers.length" class="p-6 text-center text-sm text-slate-500">No bank transfers are waiting for review.</div>
                <div v-else class="divide-y divide-slate-100">
                    <article v-for="transfer in bankTransfers" :key="transfer.id" class="grid gap-4 p-4 lg:grid-cols-[1fr_auto] lg:items-center">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <strong class="text-sm text-slate-900">{{ transfer.order_number }}</strong>
                                <span class="rounded-full bg-amber-100 px-2 py-1 text-[10px] font-bold uppercase text-amber-800">{{ transfer.payment_status.replace('_', ' ') }}</span>
                            </div>
                            <p class="mt-1 text-sm text-slate-700">{{ transfer.customer_name }} · {{ transfer.customer_phone || 'No phone' }}</p>
                            <div class="mt-2 grid gap-1 text-xs text-slate-500 sm:grid-cols-2">
                                <span>Sender account: <strong class="text-slate-700">{{ transfer.payment_details.sender_account || '—' }}</strong></span>
                                <span>Transaction ref: <strong class="text-slate-700">{{ transfer.payment_details.transaction_reference || '—' }}</strong></span>
                                <span>Declared amount: <strong class="text-slate-700">{{ money(transfer.payment_details.declared_amount || 0) }}</strong></span>
                                <span>Order amount: <strong class="text-slate-700">{{ money(transfer.grand_total) }}</strong></span>
                                <span>Location: {{ transfer.location || '—' }}</span>
                            </div>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button v-if="transfer.payment_status === 'awaiting_verification'" class="rounded-lg bg-amber-600 px-3 py-2 text-xs font-bold text-white hover:bg-amber-700" @click="approveBankTransfer(transfer)">Approve</button>
                            <button v-else class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-bold text-white hover:bg-emerald-800" @click="receiveBankTransfer(transfer)">Mark received + confirm</button>
                        </div>
                    </article>
                </div>
            </section>

            <section class="payments-panel payments-register-panel">
                <div
                    class="payments-register-toolbar"
                >
                    <div>
                        <div class="payments-section-heading">
                            <span class="payments-section-icon icon-register"><Icon name="receipt" :size="19" /></span>
                            <h2>Customer payment register</h2>
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            Receipts are posted to the general ledger as
                            customer advances.
                        </p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <input
                            v-model="search"
                            @keyup.enter="load"
                            placeholder="Search payment or customer..."
                            class="rounded-lg border border-slate-200 px-3 py-2 text-sm"
                        />
                        <select
                            v-model="filterLocation"
                            @change="load"
                            class="rounded-lg border border-slate-200 px-3 py-2 text-sm"
                        >
                            <option value="">All accessible locations</option>
                            <option
                                v-for="location in locations"
                                :key="location.id"
                                :value="String(location.id)"
                            >
                                {{ location.name }}
                            </option>
                        </select>
                        <button
                            class="rounded-lg border border-slate-200 px-3 py-2 text-sm"
                            @click="load"
                        >
                            Apply
                        </button>
                    </div>
                </div>
                <div
                    v-if="loading"
                    class="p-8 text-center text-sm text-slate-500"
                >
                    Loading payments…
                </div>
                <div v-else-if="!payments.length" class="p-10 text-center">
                    <p class="font-semibold text-slate-700">
                        No payment records found
                    </p>
                    <p class="mt-1 text-sm text-slate-500">
                        Record the first customer payment to get started.
                    </p>
                </div>
                <div v-else class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm">
                        <thead
                            class="bg-slate-50 text-xs tracking-wide text-slate-500 uppercase"
                        >
                            <tr>
                                <th class="px-4 py-3">Payment</th>
                                <th class="px-4 py-3">Customer</th>
                                <th class="px-4 py-3">Method / Account</th>
                                <th class="px-4 py-3 text-right">Received</th>
                                <th class="px-4 py-3 text-right">Allocated</th>
                                <th class="px-4 py-3 text-right">
                                    Unallocated
                                </th>
                                <th class="px-4 py-3">Date</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <tr
                                v-for="payment in payments"
                                :key="payment.id"
                                class="hover:bg-slate-50"
                            >
                                <td class="px-4 py-3">
                                    <p class="font-semibold text-slate-800">
                                        {{ payment.transaction_number }}
                                    </p>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{
                                            payment.reference ||
                                            payment.description
                                        }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-slate-700">
                                    {{ payment.customer?.name || '—' }}
                                </td>
                                <td class="px-4 py-3">
                                    <p class="text-slate-700 capitalize">
                                        {{
                                            payment.payment_method.replace(
                                                '_',
                                                ' ',
                                            )
                                        }}
                                    </p>
                                    <p class="text-xs text-slate-500">
                                        {{ payment.cash_account?.name || '—' }}
                                    </p>
                                </td>
                                <td class="px-4 py-3 text-right font-semibold">
                                    {{ money(payment.amount) }}
                                </td>
                                <td
                                    class="px-4 py-3 text-right text-emerald-700"
                                >
                                    {{ money(payment.allocated_amount) }}
                                </td>
                                <td class="px-4 py-3 text-right text-amber-700">
                                    {{ money(payment.unallocated_amount) }}
                                </td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ payment.transaction_date }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <p class="text-xs leading-5 text-slate-500">
                Accounting note: customer receipts are recorded as liabilities
                under Customer Advances. Allocation links the receipt to an
                order for operational tracking; it does not recognize sales
                revenue or alter the posted ledger entry. Refunds and payment
                reversals remain controlled through the Sales Returns / Finance
                workflows.
            </p>
        </div>

        <Teleport to="body">
        <div
            v-if="showRefundRequest"
            class="payments-modal-overlay fixed inset-0 z-[110] flex items-center justify-center p-4" role="presentation"
        >
            <form class="payments-modal-form w-full max-w-xl rounded-2xl bg-white p-6 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="refund-request-title" @submit.prevent="submitRefundRequest">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="refund-request-title" class="text-lg font-bold text-slate-900">Request SSLCommerz refund</h2>
                        <p class="mt-1 text-sm text-slate-500">The requested amount is reserved immediately. A request is not complete until SSLCommerz confirms the refund as refunded.</p>
                    </div>
                    <button type="button" class="payments-modal-close" aria-label="Close refund request dialog" @click="showRefundRequest = false"><Icon name="x" :size="17" /></button>
                </div>
                <div class="mt-5 grid gap-4">
                    <label class="grid gap-1 text-sm font-medium text-slate-700">
                        Refund amount (BDT)
                        <input v-model="refundRequest.amount" required type="number" min="0.01" step="0.01" inputmode="decimal" class="min-h-11 rounded-lg border border-slate-300 px-3" />
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">
                        Reason / remarks
                        <textarea v-model="refundRequest.remarks" required maxlength="255" rows="3" class="rounded-lg border border-slate-300 px-3 py-2" />
                    </label>
                    <p class="text-xs leading-5 text-amber-800">If the response is lost or times out, do not open a new refund form. Keep this form open and retry with the same request key, or check the refund status in the monitoring list.</p>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700" @click="showRefundRequest = false">Cancel</button>
                    <button type="submit" :disabled="saving || Number(refundRequest.amount) <= 0 || !refundRequest.remarks.trim()" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ saving ? 'Submitting…' : 'Submit refund request' }}</button>
                </div>
            </form>
        </div>
        </Teleport>

        <Teleport to="body">
        <div
            v-if="showRefundResolution"
            class="payments-modal-overlay fixed inset-0 z-[110] flex items-center justify-center p-4" role="presentation"
        >
            <form class="payments-modal-form w-full max-w-xl rounded-2xl bg-white p-6 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="refund-resolution-title" @submit.prevent="submitRefundResolution">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="refund-resolution-title" class="text-lg font-bold text-slate-900">Manually reconcile refund</h2>
                        <p class="mt-1 text-sm text-slate-500">Only proceed after checking the SSLCommerz merchant portal. This action changes the reserved refund balance and may post a finance journal.</p>
                    </div>
                    <button type="button" class="payments-modal-close" aria-label="Close refund reconciliation dialog" @click="showRefundResolution = false"><Icon name="x" :size="17" /></button>
                </div>
                <div class="mt-5 grid gap-4">
                    <label class="grid gap-1 text-sm font-medium text-slate-700">
                        Verified outcome
                        <select v-model="refundResolution.outcome" required class="min-h-11 rounded-lg border border-slate-300 px-3">
                            <option value="failed">Provider confirms refund was not processed</option>
                            <option value="refunded">Provider confirms refund was completed</option>
                        </select>
                    </label>
                    <label v-if="refundResolution.outcome === 'refunded'" class="grid gap-1 text-sm font-medium text-slate-700">
                        SSLCommerz refund reference
                        <input v-model="refundResolution.provider_reference" required maxlength="100" class="min-h-11 rounded-lg border border-slate-300 px-3" placeholder="refund_ref_id from merchant portal" />
                    </label>
                    <label class="grid gap-1 text-sm font-medium text-slate-700">
                        Merchant portal evidence / reconciliation note
                        <textarea v-model="refundResolution.evidence" required minlength="12" maxlength="1000" rows="4" class="rounded-lg border border-slate-300 px-3 py-2" placeholder="Record the merchant portal status, reference and what was verified." />
                    </label>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700" @click="showRefundResolution = false">Cancel</button>
                    <button type="submit" :disabled="saving || refundResolution.evidence.trim().length < 12 || (refundResolution.outcome === 'refunded' && !refundResolution.provider_reference.trim())" class="rounded-lg bg-amber-700 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">{{ saving ? 'Saving…' : 'Confirm reconciliation' }}</button>
                </div>
            </form>
        </div>
        </Teleport>

        <Teleport to="body">
        <div
            v-if="showModal"
            class="payments-modal-overlay fixed inset-0 z-[100] flex items-center justify-center p-4" role="presentation"
        >
            <div class="payments-modal-card w-full max-w-xl rounded-2xl bg-white p-6 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="receive-payment-title">
                <div class="flex items-start justify-between">
                    <div>
                        <h2 id="receive-payment-title" class="text-xl font-bold text-slate-900">
                            Receive customer payment
                        </h2>
                        <p class="mt-1 text-sm text-slate-500">
                            Select an order to link the receipt to its customer
                            and location.
                        </p>
                    </div>
                    <button
                        class="payments-modal-close"
                        type="button"
                        aria-label="Close receive payment dialog"
                        @click="showModal = false"
                    >
                        <Icon name="x" :size="17" />
                    </button>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <label class="sm:col-span-2"
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Sales order</span
                        ><select
                            v-model="form.order_id"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                        >
                            <option value="">Select order</option>
                            <option
                                v-for="order in orders"
                                :key="order.id"
                                :value="String(order.id)"
                            >
                                {{ order.order_number }} ·
                                {{ order.customer_name }} · Due
                                {{ money(order.due_amount) }}
                            </option>
                        </select></label
                    >
                    <div
                        v-if="selectedOrder"
                        class="rounded-lg bg-slate-50 p-3 text-sm sm:col-span-2"
                    >
                        <div class="flex justify-between">
                            <span class="text-slate-500">Order total</span
                            ><strong>{{
                                money(selectedOrder.grand_total)
                            }}</strong>
                        </div>
                        <div class="mt-1 flex justify-between">
                            <span class="text-slate-500">Previously paid</span
                            ><strong>{{
                                money(selectedOrder.paid_amount)
                            }}</strong>
                        </div>
                        <div class="mt-1 flex justify-between">
                            <span class="text-slate-500">Outstanding</span
                            ><strong class="text-emerald-700">{{
                                money(selectedOrder.due_amount)
                            }}</strong>
                        </div>
                    </div>
                    <label
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Amount (BDT)</span
                        ><input
                            v-model="form.amount"
                            type="number"
                            min="0.01"
                            step="0.01"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                    /></label>
                    <label
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Payment date</span
                        ><input
                            v-model="form.transaction_date"
                            type="date"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                    /></label>
                    <label
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Payment method</span
                        ><select
                            v-model="form.payment_method"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                        >
                            <option value="cash">Cash</option>
                            <option value="bank">Bank transfer</option>
                            <option value="mobile_banking">
                                Mobile banking
                            </option>
                            <option value="card">Card</option>
                            <option value="other">Other</option>
                        </select></label
                    >
                    <label
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Receive into</span
                        ><select
                            v-model="form.cash_account_id"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                        >
                            <option value="">Select account</option>
                            <option
                                v-for="account in cashAccounts"
                                :key="account.id"
                                :value="String(account.id)"
                            >
                                {{ account.code }} · {{ account.name }}
                            </option>
                        </select></label
                    >
                    <label
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Reference</span
                        ><input
                            v-model="form.reference"
                            placeholder="Transaction / cheque reference"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                    /></label>
                    <label
                        ><span
                            class="mb-1 block text-sm font-medium text-slate-700"
                            >Description</span
                        ><input
                            v-model="form.description"
                            required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2.5"
                    /></label>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button
                        class="rounded-lg border border-slate-200 px-4 py-2 text-sm"
                        @click="showModal = false"
                    >
                        Cancel</button
                    ><button
                        :disabled="
                            saving || !selectedOrder || !form.cash_account_id
                        "
                        class="rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white disabled:opacity-50"
                        @click="saveReceipt"
                    >
                        {{ saving ? 'Saving…' : 'Record payment' }}
                    </button>
                </div>
            </div>
        </div>
        </Teleport>
    </ErpLayout>
</template>

<style scoped>
.payments-enterprise-page {
    width: 100%;
    max-width: 1600px;
    margin: 0 auto;
    padding: clamp(18px, 2.2vw, 32px);
    display: grid;
    gap: 20px;
    color: var(--foreground, #172033);
}
.payments-enterprise-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.payments-heading-block { display: block; min-width: 0; }
.payments-enterprise-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 14px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.payments-enterprise-breadcrumb a { color: inherit; text-decoration: none; }
.payments-enterprise-breadcrumb strong { color: var(--foreground, #344054); font-weight: 650; }
.payments-enterprise-title { display: flex; align-items: center; gap: 14px; }
.payments-enterprise-title .payments-title-icon {
    display: grid;
    place-items: center;
    width: 52px;
    height: 52px;
    flex: 0 0 52px;
    border: 1px solid #ccefe1;
    border-radius: 16px;
    background: linear-gradient(145deg, #effcf6, #e2f6ed);
    color: #059669;
}
.payments-enterprise-title h1 {
    margin: 2px 0 0;
    color: var(--foreground, #172033);
    font-size: clamp(25px, 2.2vw, 32px);
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.04em;
}
.payments-enterprise-title p:last-child {
    margin: 6px 0 0;
    color: var(--muted-foreground, #788397);
    font-size: 13px;
    line-height: 1.55;
}
.payments-enterprise-actions { display: flex; align-items: center; gap: 9px; }
.payments-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 16px;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 650;
    white-space: nowrap;
    cursor: pointer;
    transition: .16s ease;
}
.payments-button-primary {
    color: #fff;
    background: #059669;
    border-color: #059669;
    box-shadow: 0 5px 14px #05966920;
}
.payments-button-primary:hover { background: #047857; transform: translateY(-1px); }
.payments-button-secondary {
    color: var(--foreground, #344054);
    background: var(--card, #fff);
    border-color: var(--border, #dfe5ef);
}
.payments-button-secondary:hover { background: var(--muted, #f8fafc); }
.payments-alert {
    display: flex;
    align-items: flex-start;
    padding: 13px 15px;
    border-radius: 12px;
    font-size: 13px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}
.payments-alert-error { border: 1px solid #fecaca; background: #fff1f2; color: #be123c; }
.payments-alert-success { border: 1px solid #a7f3d0; background: #ecfdf5; color: #047857; }
.payments-metrics-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}
.payments-metric-card {
    min-width: 0;
    padding: 19px 20px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 17px;
    background: var(--card, #fff);
    box-shadow: 0 6px 20px #10204005;
}
.payments-metric-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.payments-metric-top p { margin: 0; color: var(--muted-foreground, #788397); font-size: 12px; font-weight: 600; }
.payments-metric-icon {
    display: grid;
    place-items: center;
    width: 39px;
    height: 39px;
    flex: 0 0 39px;
    border-radius: 12px;
}
.payments-metric-icon.icon-blue { color: #2563eb; background: #eff6ff; border: 1px solid #dbeafe; }
.payments-metric-icon.icon-green { color: #059669; background: #ecfdf5; border: 1px solid #d1fae5; }
.payments-metric-icon.icon-amber { color: #b7791f; background: #fffbeb; border: 1px solid #fef3c7; }
.payments-metric-value {
    margin: 13px 0 0;
    color: var(--foreground, #172033);
    font-size: clamp(24px, 2vw, 29px);
    line-height: 1.2;
    font-weight: 760;
    letter-spacing: -.035em;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}
.payments-panel {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 18px;
    background: var(--card, #fff);
    box-shadow: 0 8px 24px #10204006;
}
.payments-panel-heading {
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding: 18px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
    background: var(--card, #fff);
}
.payments-panel-heading h2 {
    margin: 0;
    color: var(--foreground, #172033);
    font-size: 16px;
    font-weight: 720;
    letter-spacing: -.02em;
}
.payments-panel-heading p {
    margin: 0;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    line-height: 1.55;
}
.payments-panel > .grid,
.payments-panel > form { padding: 20px 22px; }
.payments-panel input:not([type=checkbox]):not([type=file]),
.payments-panel select,
.payments-panel textarea,
.payments-enterprise-page input:not([type=checkbox]):not([type=file]),
.payments-enterprise-page select,
.payments-enterprise-page textarea {
    min-height: 41px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px;
    background: var(--background, #fff);
    padding: 9px 11px;
    color: var(--foreground, #172033);
    font-size: 13px;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.payments-panel input:focus,
.payments-panel select:focus,
.payments-panel textarea:focus {
    border-color: #34b58a;
    box-shadow: 0 0 0 3px #05966916;
}
.payments-panel input[type=file] {
    width: 100%;
    min-height: 42px;
    border: 1px dashed var(--border, #cbd5e1);
    border-radius: 10px;
    padding: 9px;
    background: var(--muted, #f8fafc);
    color: var(--foreground, #344054);
    font-size: 12px;
}
.payments-panel label { color: var(--muted-foreground, #667085); }
.payments-panel strong { color: var(--foreground, #344054); }
.payments-panel .text-slate-500,
.payments-panel .text-xs.text-slate-600 { color: var(--muted-foreground, #788397); }
.payments-panel .text-slate-900,
.payments-panel .text-slate-800 { color: var(--foreground, #172033); }
.payments-panel .bg-violet-50\/70,
.payments-panel .bg-amber-50\/70,
.payments-panel .bg-amber-50\/60,
.payments-panel .bg-sky-50\/70 { background: var(--muted, #f8fafc); }
.payments-panel .border-violet-100,
.payments-panel .border-amber-100,
.payments-panel .border-sky-100 { border-color: var(--border, #e8edf4); }
.payments-panel article { transition: background .15s ease; }
.payments-monitoring-panel > .divide-y > article,
.payments-bank-transfer-panel > .divide-y > article {
    padding: 18px 22px;
    border-color: var(--border, #edf0f5);
}
.payments-monitoring-panel article:hover,
.payments-bank-transfer-panel article:hover { background: color-mix(in srgb, var(--muted, #f8fafc) 55%, transparent); }
.payments-monitoring-panel article .rounded-xl.border,
.payments-monitoring-panel article .rounded-xl.bg-slate-50 {
    border-color: var(--border, #e2e8f0);
    background: var(--muted, #f8fafc);
}
.payments-register-toolbar {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
}
.payments-register-toolbar h2 {
    margin: 0;
    color: var(--foreground, #172033);
    font-size: 17px;
    font-weight: 720;
}
.payments-register-toolbar p { margin: 5px 0 0; color: var(--muted-foreground, #788397); font-size: 12px; }
.payments-register-toolbar > div:last-child { display: flex; flex-wrap: wrap; gap: 8px; }
.payments-register-toolbar input,
.payments-register-toolbar select { min-width: 160px; }
.payments-panel .overflow-x-auto { max-width: 100%; overflow-x: auto; }
.payments-panel table { width: 100%; border-collapse: collapse; white-space: nowrap; }
.payments-panel thead { background: var(--muted, #f8fafc); }
.payments-panel th {
    padding: 12px 15px;
    color: var(--muted-foreground, #788397);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .07em;
    text-align: left;
    text-transform: uppercase;
}
.payments-panel td {
    padding: 13px 15px;
    border-top: 1px solid var(--border, #edf0f5);
    color: var(--foreground, #344054);
    font-size: 12px;
    vertical-align: middle;
}
.payments-panel tbody tr:hover { background: color-mix(in srgb, var(--muted, #f8fafc) 65%, transparent); }
.payments-panel button:not(.payments-button) {
    border-radius: 9px;
    transition: .15s ease;
}
.payments-panel button:disabled { opacity: .5; cursor: not-allowed; }
.payments-settlement-panel .md\:col-span-3 { min-width: 0; }
.payments-settlement-panel form > div:last-child {
    align-items: center;
    padding-top: 5px;
}
.payments-enterprise-page .fixed form,
.payments-enterprise-page .fixed > div {
    max-height: calc(100vh - 32px);
    overflow-y: auto;
}
.payments-enterprise-page .fixed form,
.payments-enterprise-page .fixed > div {
    border: 1px solid #e5eaf1;
    border-radius: 18px;
}
.payments-enterprise-page .fixed button { min-height: 38px; }
.payments-enterprise-page .fixed button.bg-emerald-600,
.payments-enterprise-page .fixed button.bg-emerald-700 {
    background: #059669;
    color: white;
}
@media (max-width: 1100px) {
    .payments-enterprise-page { padding: 20px; }
    .payments-metrics-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .payments-register-toolbar { align-items: flex-start; flex-direction: column; }
    .payments-register-toolbar > div:last-child { width: 100%; }
}
@media (max-width: 760px) {
    .payments-enterprise-page { padding: 16px; gap: 16px; }
    .payments-enterprise-hero { align-items: flex-start; flex-direction: column; }
    .payments-enterprise-actions { width: 100%; }
    .payments-enterprise-actions .payments-button { flex: 1; }
    .payments-metrics-grid { grid-template-columns: 1fr; gap: 10px; }
    .payments-metric-card { padding: 16px; }
    .payments-panel-heading { padding: 16px; }
    .payments-panel > .grid,
    .payments-panel > form { padding: 16px; }
    .payments-monitoring-panel > .divide-y > article,
    .payments-bank-transfer-panel > .divide-y > article { padding: 15px 16px; }
    .payments-register-toolbar { padding: 16px; }
    .payments-register-toolbar > div:last-child { display: grid; grid-template-columns: 1fr; }
    .payments-register-toolbar input,
    .payments-register-toolbar select { width: 100%; min-width: 0; }
}
@media (max-width: 420px) {
    .payments-enterprise-title { align-items: flex-start; gap: 10px; }
    .payments-enterprise-title .payments-title-icon { width: 44px; height: 44px; flex-basis: 44px; }
    .payments-enterprise-title h1 { font-size: 24px; }
    .payments-enterprise-title p:last-child { font-size: 12px; }
    .payments-enterprise-actions { flex-direction: column; align-items: stretch; }
    .payments-enterprise-actions .payments-button { width: 100%; }
    .payments-metric-value { font-size: 23px; }
    .payments-panel table { min-width: 760px; }
}

/* Payments workspace — final enterprise visual layer */
.payments-enterprise-page {
    width: 100%;
    max-width: 1600px;
    margin-inline: auto;
    padding: clamp(18px, 2.2vw, 32px);
    display: grid;
    gap: 20px;
    color: var(--foreground, #172033);
}
.payments-enterprise-page .payments-enterprise-hero {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.payments-enterprise-page .payments-heading-block {
    display: block;
    width: auto;
    min-width: 0;
    flex: 1 1 520px;
}
.payments-enterprise-page .payments-enterprise-breadcrumb {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 14px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.payments-enterprise-page .payments-enterprise-breadcrumb a {
    color: inherit;
    text-decoration: none;
}
.payments-enterprise-page .payments-enterprise-breadcrumb strong {
    color: var(--foreground, #344054);
    font-weight: 650;
}
.payments-enterprise-page .payments-enterprise-title {
    display: flex;
    align-items: center;
    gap: 14px;
}
.payments-enterprise-page .payments-enterprise-title .payments-title-icon {
    display: grid;
    place-items: center;
    width: 52px;
    height: 52px;
    flex: 0 0 52px;
    border: 1px solid #ccefe1;
    border-radius: 16px;
    background: linear-gradient(145deg, #effcf6, #e2f6ed);
    color: #059669;
}
.payments-enterprise-page .payments-enterprise-title h1 {
    margin: 2px 0 0;
    color: var(--foreground, #172033);
    font-size: clamp(25px, 2.2vw, 32px);
    line-height: 1.2;
    font-weight: 750;
    letter-spacing: -.04em;
}
.payments-enterprise-page .payments-enterprise-title p:last-child {
    margin: 6px 0 0;
    color: var(--muted-foreground, #788397);
    font-size: 13px;
    line-height: 1.55;
}
.payments-enterprise-page .payments-enterprise-actions {
    display: flex;
    align-items: center;
    gap: 9px;
}
.payments-enterprise-page .payments-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 0 16px;
    border: 1px solid transparent;
    border-radius: 11px;
    font-size: 13px;
    font-weight: 650;
    white-space: nowrap;
    cursor: pointer;
    transition: .16s ease;
}
.payments-enterprise-page .payments-button-primary {
    color: #fff;
    background: #059669;
    border-color: #059669;
    box-shadow: 0 5px 14px #05966920;
}
.payments-enterprise-page .payments-button-primary:hover {
    background: #047857;
    border-color: #047857;
    transform: translateY(-1px);
}
.payments-enterprise-page .payments-button-secondary {
    color: var(--foreground, #344054);
    background: var(--card, #fff);
    border-color: var(--border, #dfe5ef);
}
.payments-enterprise-page .payments-button-secondary:hover {
    background: var(--muted, #f8fafc);
}
.payments-enterprise-page .payments-alert {
    display: flex;
    align-items: flex-start;
    padding: 13px 15px;
    border-radius: 12px;
    font-size: 13px;
    line-height: 1.6;
    overflow-wrap: anywhere;
}
.payments-enterprise-page .payments-alert-error {
    border: 1px solid #fecaca;
    background: #fff1f2;
    color: #be123c;
}
.payments-enterprise-page .payments-alert-success {
    border: 1px solid #a7f3d0;
    background: #ecfdf5;
    color: #047857;
}
.payments-enterprise-page .payments-metrics-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}
.payments-enterprise-page .payments-metric-card {
    min-width: 0;
    padding: 19px 20px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 17px;
    background: var(--card, #fff);
    box-shadow: 0 6px 20px #10204005;
    transition: transform .16s ease, box-shadow .16s ease;
}
.payments-enterprise-page .payments-metric-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px #1020400c;
}
.payments-enterprise-page .payments-metric-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.payments-enterprise-page .payments-metric-top p {
    margin: 0;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    font-weight: 650;
}
.payments-enterprise-page .payments-metric-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 42px;
    flex: 0 0 44px;
    border-radius: 13px;
}
.payments-enterprise-page .payments-metric-icon.icon-blue {
    color: #2563eb; background: #eff6ff; border: 1px solid #dbeafe;
}
.payments-enterprise-page .payments-metric-icon.icon-green {
    color: #059669; background: #ecfdf5; border: 1px solid #d1fae5;
}
.payments-enterprise-page .payments-metric-icon.icon-amber {
    color: #b7791f; background: #fffbeb; border: 1px solid #fef3c7;
}
.payments-enterprise-page .payments-metric-value {
    margin: 13px 0 0;
    color: var(--foreground, #172033);
    font-size: clamp(24px, 2vw, 29px);
    line-height: 1.2;
    font-weight: 760;
    letter-spacing: -.035em;
    font-variant-numeric: tabular-nums;
    overflow-wrap: anywhere;
}
.payments-enterprise-page .payments-panel {
    min-width: 0;
    overflow: hidden;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 18px;
    background: var(--card, #fff);
    box-shadow: 0 8px 24px #10204006;
}
.payments-enterprise-page .payments-panel-heading {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 18px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
    background: var(--card, #fff);
}
.payments-enterprise-page .payments-section-heading {
    display: flex;
    align-items: center;
    gap: 11px;
}
.payments-enterprise-page .payments-section-heading h2 {
    margin: 0;
    color: var(--foreground, #172033);
    font-size: 16px;
    font-weight: 720;
    letter-spacing: -.02em;
}
.payments-enterprise-page .payments-section-icon {
    display: grid;
    place-items: center;
    width: 38px;
    height: 38px;
    flex: 0 0 38px;
    border: 1px solid #d1fae5;
    border-radius: 12px;
    background: #effcf6;
    color: #059669;
}
.payments-enterprise-page .payments-section-icon.icon-monitoring {
    border-color: #dbeafe; background: #eff6ff; color: #2563eb;
}
.payments-enterprise-page .payments-section-icon.icon-settlement {
    border-color: #fef3c7; background: #fffbeb; color: #b7791f;
}
.payments-enterprise-page .payments-section-icon.icon-bank {
    border-color: #e0e7ff; background: #eef2ff; color: #4f46e5;
}
.payments-enterprise-page .payments-section-icon.icon-register {
    border-color: #d1fae5; background: #effcf6; color: #059669;
}
.payments-enterprise-page .payments-panel-heading > p {
    margin: 0 0 0 49px;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
    line-height: 1.55;
}
.payments-enterprise-page .payments-panel > .grid,
.payments-enterprise-page .payments-panel > form {
    padding: 20px 22px;
}
.payments-enterprise-page .payments-panel input:not([type=checkbox]):not([type=file]),
.payments-enterprise-page .payments-panel select,
.payments-enterprise-page .payments-panel textarea {
    min-height: 41px;
    border: 1px solid var(--border, #dfe5ef);
    border-radius: 10px;
    background: var(--background, #fff);
    padding: 9px 11px;
    color: var(--foreground, #172033);
    font-size: 13px;
    outline: none;
    transition: border-color .15s ease, box-shadow .15s ease;
}
.payments-enterprise-page .payments-panel input:focus,
.payments-enterprise-page .payments-panel select:focus,
.payments-enterprise-page .payments-panel textarea:focus {
    border-color: #34b58a;
    box-shadow: 0 0 0 3px #05966916;
}
.payments-enterprise-page .payments-panel input[type=file] {
    width: 100%;
    min-height: 42px;
    border: 1px dashed var(--border, #cbd5e1);
    border-radius: 10px;
    padding: 9px;
    background: var(--muted, #f8fafc);
    color: var(--foreground, #344054);
    font-size: 12px;
}
.payments-enterprise-page .payments-panel label {
    color: var(--muted-foreground, #667085);
}
.payments-enterprise-page .payments-panel strong {
    color: var(--foreground, #344054);
}
.payments-enterprise-page .payments-panel .text-slate-500,
.payments-enterprise-page .payments-panel .text-xs.text-slate-600 {
    color: var(--muted-foreground, #788397);
}
.payments-enterprise-page .payments-panel .text-slate-900,
.payments-enterprise-page .payments-panel .text-slate-800 {
    color: var(--foreground, #172033);
}
.payments-enterprise-page .payments-panel .bg-violet-50\/70,
.payments-enterprise-page .payments-panel .bg-amber-50\/70,
.payments-enterprise-page .payments-panel .bg-amber-50\/60,
.payments-enterprise-page .payments-panel .bg-sky-50\/70 {
    background: var(--muted, #f8fafc);
}
.payments-enterprise-page .payments-panel .border-violet-100,
.payments-enterprise-page .payments-panel .border-amber-100,
.payments-enterprise-page .payments-panel .border-sky-100 {
    border-color: var(--border, #e8edf4);
}
.payments-enterprise-page .payments-monitoring-panel > .divide-y > article,
.payments-enterprise-page .payments-bank-transfer-panel > .divide-y > article {
    padding: 18px 22px;
    border-color: var(--border, #edf0f5);
}
.payments-enterprise-page .payments-monitoring-panel article:hover,
.payments-enterprise-page .payments-bank-transfer-panel article:hover {
    background: color-mix(in srgb, var(--muted, #f8fafc) 55%, transparent);
}
.payments-enterprise-page .payments-register-toolbar {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 14px;
    padding: 18px 22px;
    border-bottom: 1px solid var(--border, #e8edf4);
}
.payments-enterprise-page .payments-register-toolbar h2 {
    margin: 0;
    color: var(--foreground, #172033);
    font-size: 17px;
    font-weight: 720;
}
.payments-enterprise-page .payments-register-toolbar p {
    margin: 5px 0 0;
    color: var(--muted-foreground, #788397);
    font-size: 12px;
}
.payments-enterprise-page .payments-register-toolbar > div:last-child {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.payments-enterprise-page .payments-register-toolbar input,
.payments-enterprise-page .payments-register-toolbar select {
    min-width: 160px;
}
.payments-enterprise-page .payments-panel .overflow-x-auto {
    max-width: 100%;
    overflow-x: auto;
}
.payments-enterprise-page .payments-panel table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}
.payments-enterprise-page .payments-panel thead {
    background: var(--muted, #f8fafc);
}
.payments-enterprise-page .payments-panel th {
    padding: 12px 15px;
    color: var(--muted-foreground, #788397);
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .07em;
    text-align: left;
    text-transform: uppercase;
}
.payments-enterprise-page .payments-panel td {
    padding: 13px 15px;
    border-top: 1px solid var(--border, #edf0f5);
    color: var(--foreground, #344054);
    font-size: 12px;
    vertical-align: middle;
}
.payments-enterprise-page .payments-panel tbody tr:hover {
    background: color-mix(in srgb, var(--muted, #f8fafc) 65%, transparent);
}
.payments-enterprise-page .payments-panel button:not(.payments-button) {
    border-radius: 9px;
    transition: .15s ease;
}
.payments-enterprise-page .payments-panel button:disabled {
    opacity: .5;
    cursor: not-allowed;
}
.payments-enterprise-page button.bg-violet-700,
.payments-enterprise-page button.bg-sky-700 {
    min-height: 40px;
    border: 1px solid #059669;
    border-radius: 10px;
    background: #059669;
    color: #fff;
    padding: 9px 14px;
    font-size: 12px;
    font-weight: 700;
}
.payments-enterprise-page button.bg-violet-700:hover,
.payments-enterprise-page button.bg-sky-700:hover {
    background: #047857;
}
.payments-enterprise-page .payments-settlement-panel form > div:last-child {
    align-items: center;
    padding-top: 5px;
}
.payments-enterprise-page .payments-settlement-panel form > div:last-child p {
    max-width: 780px;
    color: var(--muted-foreground, #788397);
    font-size: 11px;
    line-height: 1.6;
}
.payments-enterprise-page .payments-enterprise-page .fixed form,
.payments-enterprise-page .fixed > div {
    max-height: calc(100vh - 32px);
    overflow-y: auto;
}
.payments-enterprise-page .fixed form,
.payments-enterprise-page .fixed > div {
    border: 1px solid var(--border, #e5eaf1);
    border-radius: 18px;
}
.payments-enterprise-page .fixed button {
    min-height: 38px;
}
.payments-enterprise-page .fixed button.bg-emerald-600,
.payments-enterprise-page .fixed button.bg-emerald-700 {
    background: #059669;
    color: #fff;
}
@media (max-width: 1100px) {
    .payments-enterprise-page { padding: 20px; }
    .payments-enterprise-page .payments-register-toolbar {
        align-items: flex-start;
        flex-direction: column;
    }
    .payments-enterprise-page .payments-register-toolbar > div:last-child {
        width: 100%;
    }
}
@media (max-width: 760px) {
    .payments-enterprise-page { padding: 16px; gap: 16px; }
    .payments-enterprise-page .payments-enterprise-hero {
        align-items: flex-start;
        flex-direction: column;
    }
    .payments-enterprise-page .payments-enterprise-actions { width: 100%; }
    .payments-enterprise-page .payments-enterprise-actions .payments-button { flex: 1; }
    .payments-enterprise-page .payments-metrics-grid {
        grid-template-columns: 1fr;
        gap: 10px;
    }
    .payments-enterprise-page .payments-metric-card { padding: 16px; }
    .payments-enterprise-page .payments-panel-heading { padding: 16px; }
    .payments-enterprise-page .payments-panel-heading > p { margin-left: 0; }
    .payments-enterprise-page .payments-panel > .grid,
    .payments-enterprise-page .payments-panel > form { padding: 16px; }
    .payments-enterprise-page .payments-monitoring-panel > .divide-y > article,
    .payments-enterprise-page .payments-bank-transfer-panel > .divide-y > article {
        padding: 15px 16px;
    }
    .payments-enterprise-page .payments-register-toolbar { padding: 16px; }
    .payments-enterprise-page .payments-register-toolbar > div:last-child {
        display: grid;
        grid-template-columns: 1fr;
    }
    .payments-enterprise-page .payments-register-toolbar input,
    .payments-enterprise-page .payments-register-toolbar select {
        width: 100%;
        min-width: 0;
    }
}
@media (max-width: 420px) {
    .payments-enterprise-page .payments-enterprise-title {
        align-items: flex-start;
        gap: 10px;
    }
    .payments-enterprise-page .payments-enterprise-title .payments-title-icon {
        width: 44px; height: 44px; flex-basis: 44px;
    }
    .payments-enterprise-page .payments-enterprise-title h1 { font-size: 24px; }
    .payments-enterprise-page .payments-enterprise-title p:last-child { font-size: 12px; }
    .payments-enterprise-page .payments-enterprise-actions {
        flex-direction: column;
        align-items: stretch;
    }
    .payments-enterprise-page .payments-enterprise-actions .payments-button { width: 100%; }
    .payments-enterprise-page .payments-metric-value { font-size: 23px; }
    .payments-enterprise-page .payments-panel table { min-width: 760px; }
}


/* MADINA Scale · Payments modal, confirmation and notification system */
.payments-enterprise-page .payments-modal-overlay {
    z-index: 1000;
    padding: clamp(12px, 2.4vw, 34px);
    overflow-y: auto;
    isolation: isolate;
    background: rgba(7, 13, 24, .80);
    -webkit-backdrop-filter: blur(14px) saturate(112%);
    backdrop-filter: blur(14px) saturate(112%);
}
.payments-enterprise-page .payments-modal-form,
.payments-enterprise-page .payments-modal-card {
    display: flex;
    flex-direction: column;
    width: min(760px, calc(100vw - 24px));
    max-height: 92dvh;
    min-height: 0;
    overflow: hidden;
    padding: 0;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 22px;
    background-color: #ffffff !important;
    background-image: none !important;
    opacity: 1 !important;
    color: var(--foreground, #182230);
    box-shadow: 0 34px 96px rgba(2, 8, 23, .34), 0 8px 24px rgba(2, 8, 23, .12);
}
.payments-enterprise-page .payments-modal-form > div:first-child,
.payments-enterprise-page .payments-modal-card > div:first-child {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    flex: 0 0 auto;
    padding: 22px 26px;
    border-bottom: 1px solid var(--border, #e8edf3);
    background: color-mix(in srgb, var(--card, #fff) 94%, #078765 6%);
}
.payments-enterprise-page .payments-modal-form h2,
.payments-enterprise-page .payments-modal-card h2 {
    margin: 0;
    color: var(--foreground, #182230);
    font-size: clamp(19px, 2vw, 23px);
    line-height: 1.3;
    font-weight: 780;
    letter-spacing: -.025em;
}
.payments-enterprise-page .payments-modal-form > div:first-child p,
.payments-enterprise-page .payments-modal-card > div:first-child p {
    max-width: 650px;
    margin-top: 7px;
    color: var(--muted-foreground, #667487);
    font-size: 12px;
    line-height: 1.6;
}
.payments-enterprise-page .payments-modal-close {
    display: inline-grid;
    place-items: center;
    width: 44px;
    height: 42px;
    flex: 0 0 44px;
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 12px;
    background: #ffffff;
    color: #667085;
    font-size: 0;
    line-height: 1;
    cursor: pointer;
    transition: .18s ease;
}
.payments-enterprise-page .payments-modal-close:hover {
    border-color: #b9dfcf;
    background: #effaf4;
    color: #078765;
}
.payments-enterprise-page .payments-modal-form > div:nth-child(2),
.payments-enterprise-page .payments-modal-card > div:nth-child(2) {
    min-height: 0;
    overflow-y: auto;
    overflow-x: hidden;
    overscroll-behavior: contain;
    padding: 23px 26px;
    scrollbar-gutter: stable;
}
.payments-enterprise-page .payments-modal-form > div:last-child,
.payments-enterprise-page .payments-modal-card > div:last-child {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex: 0 0 auto;
    gap: 9px;
    margin: 0;
    padding: 14px 26px;
    border-top: 1px solid var(--border, #e8edf3);
    background: color-mix(in srgb, var(--card, #fff) 96%, transparent);
}
.payments-enterprise-page .payments-modal-form label,
.payments-enterprise-page .payments-modal-card label {
    color: var(--foreground, #344054);
    font-size: 12px;
    font-weight: 650;
    line-height: 1.5;
}
.payments-enterprise-page .payments-modal-form input:not([type=checkbox]):not([type=radio]),
.payments-enterprise-page .payments-modal-form select,
.payments-enterprise-page .payments-modal-form textarea,
.payments-enterprise-page .payments-modal-card input:not([type=checkbox]):not([type=radio]),
.payments-enterprise-page .payments-modal-card select,
.payments-enterprise-page .payments-modal-card textarea {
    width: 100%;
    min-height: 42px;
    border: 1px solid var(--border, #dfe5ef) !important;
    border-radius: 10px !important;
    background: var(--background, #fff) !important;
    color: var(--foreground, #182230) !important;
    padding: 9px 12px;
    font-size: 13px;
    outline: none;
    box-shadow: inset 0 1px 2px rgba(15, 23, 42, .025);
    transition: border-color .16s ease, box-shadow .16s ease;
}
.payments-enterprise-page .payments-modal-form textarea,
.payments-enterprise-page .payments-modal-card textarea { min-height: 96px; }
.payments-enterprise-page .payments-modal-form input:focus,
.payments-enterprise-page .payments-modal-form select:focus,
.payments-enterprise-page .payments-modal-form textarea:focus,
.payments-enterprise-page .payments-modal-card input:focus,
.payments-enterprise-page .payments-modal-card select:focus,
.payments-enterprise-page .payments-modal-card textarea:focus {
    border-color: #078765 !important;
    box-shadow: 0 0 0 3px rgba(7, 135, 101, .12) !important;
}
.payments-enterprise-page .payments-modal-form .bg-slate-50 {
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 13px;
    background: var(--muted, #f8fafc);
}
.payments-enterprise-page .payments-modal-form button:not(.payments-modal-close),
.payments-enterprise-page .payments-modal-card button {
    min-height: 40px;
    border-radius: 10px;
    font-size: 12px;
    font-weight: 700;
    transition: .16s ease;
}
.payments-enterprise-page .payments-modal-form button:disabled,
.payments-enterprise-page .payments-modal-card button:disabled {
    cursor: not-allowed;
    opacity: .52;
}
.payments-enterprise-page .payments-modal-form button.bg-emerald-700,
.payments-enterprise-page .payments-modal-card button.bg-emerald-600 {
    background: #078765;
    box-shadow: 0 5px 14px rgba(7, 135, 101, .15);
}
.payments-enterprise-page .payments-modal-form button.bg-amber-700 {
    background: #bd8424;
}
.payments-enterprise-page .payments-modal-form button.border,
.payments-enterprise-page .payments-modal-card button.border {
    border-color: var(--border, #dfe5ef);
    background: var(--card, #fff);
    color: var(--foreground, #344054);
}
.payments-enterprise-page .payments-modal-form button.border:hover,
.payments-enterprise-page .payments-modal-card button.border:hover {
    background: var(--muted, #f8fafc);
}
.payments-enterprise-page .payments-alert { display: none; }

/* SweetAlert2 confirmations and top-right toast alerts */
:global(.swal2-container) { z-index: 2200 !important; }
:global(.ms-swal-dialog),
:global(.ms-swal-toast) {
    border: 1px solid var(--border, #e2e8f0) !important;
    background: var(--card, #fff) !important;
    color: var(--foreground, #182230) !important;
    font-family: inherit !important;
}
:global(.ms-swal-dialog) {
    width: min(480px, calc(100vw - 28px)) !important;
    padding: 24px !important;
    border-radius: 20px !important;
    box-shadow: 0 30px 90px rgba(2, 8, 23, .26) !important;
}
:global(.ms-swal-toast) {
    width: min(410px, calc(100vw - 28px)) !important;
    padding: 13px 14px !important;
    border-radius: 15px !important;
    box-shadow: 0 16px 44px rgba(15, 35, 25, .18) !important;
}
:global(.swal2-title) {
    color: var(--foreground, #182230) !important;
    font-size: 18px !important;
    font-weight: 780 !important;
    letter-spacing: -.02em !important;
}
:global(.swal2-html-container),
:global(.swal2-validation-message) {
    color: var(--muted-foreground, #667487) !important;
    font-size: 13px !important;
    line-height: 1.55 !important;
}
:global(.swal2-input-label) {
    color: var(--foreground, #344054) !important;
    font-size: 12px !important;
    font-weight: 650 !important;
}
:global(.swal2-textarea) {
    min-height: 112px !important;
    border: 1px solid var(--border, #dfe5ef) !important;
    border-radius: 11px !important;
    background: var(--background, #fff) !important;
    color: var(--foreground, #182230) !important;
    font: inherit !important;
    font-size: 13px !important;
    box-shadow: none !important;
}
:global(.swal2-textarea:focus) {
    border-color: #078765 !important;
    box-shadow: 0 0 0 3px rgba(7, 135, 101, .12) !important;
}
:global(.swal2-actions button) {
    min-height: 40px !important;
    border-radius: 10px !important;
    padding-inline: 17px !important;
    font-size: 12px !important;
    font-weight: 700 !important;
}
:global(.dark .payments-modal-form),
:global(.dark .payments-modal-card) {
    --card: #111b24;
    --background: #17242d;
    --foreground: #e7eef1;
    --muted: #1a2932;
    --muted-foreground: #9aabb2;
    --border: #2b3b44;
    background-color: #111b24 !important;
    background-image: none !important;
    opacity: 1 !important;
    color: var(--foreground);
}
:global(.dark .payments-modal-form > div:first-child),
:global(.dark .payments-modal-card > div:first-child),
:global(.dark .payments-modal-form > div:last-child),
:global(.dark .payments-modal-card > div:last-child) {
    border-color: #2b3b44;
    background: #14212a;
}
:global(.dark .payments-modal-form h2),
:global(.dark .payments-modal-card h2),
:global(.dark .payments-modal-form label),
:global(.dark .payments-modal-card label) { color: #e7eef1; }
:global(.dark .payments-modal-form > div:first-child p),
:global(.dark .payments-modal-card > div:first-child p) { color: #9aabb2; }
:global(.dark .payments-modal-close) {
    border-color: #34464e;
    background: #1a2932;
    color: #a9b8bd;
}
:global(.dark .payments-modal-form .bg-slate-50) {
    border-color: #2b3b44;
    background: #17242d;
}
@media (max-width: 680px) {
    .payments-enterprise-page .payments-modal-overlay { padding: 8px; }
    .payments-enterprise-page .payments-modal-form,
    .payments-enterprise-page .payments-modal-card {
        width: calc(100vw - 16px);
        max-height: 94dvh;
        border-radius: 18px;
    }
    .payments-enterprise-page .payments-modal-form > div:first-child,
    .payments-enterprise-page .payments-modal-card > div:first-child {
        padding: 17px 18px;
    }
    .payments-enterprise-page .payments-modal-form > div:nth-child(2),
    .payments-enterprise-page .payments-modal-card > div:nth-child(2) { padding: 17px 18px; }
    .payments-enterprise-page .payments-modal-form > div:last-child,
    .payments-enterprise-page .payments-modal-card > div:last-child {
        flex-wrap: wrap;
        padding: 12px 18px calc(12px + env(safe-area-inset-bottom));
    }
    .payments-enterprise-page .payments-modal-form > div:last-child button,
    .payments-enterprise-page .payments-modal-card > div:last-child button { flex: 1 1 auto; }
}
@media (prefers-reduced-motion: reduce) {
    .payments-enterprise-page .payments-modal-form *,
    .payments-enterprise-page .payments-modal-card * { transition: none !important; animation: none !important; }
}



/* Payments modal viewport layer — align with the Customers modal system.
   Teleport keeps the overlay outside page stacking/overflow contexts. */
:global(.payments-modal-overlay) {
    position: fixed !important;
    inset: 0 !important;
    z-index: 1500 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    overflow-y: auto !important;
    overscroll-behavior: contain;
    padding: 20px !important;
    background: rgb(15 23 42 / 54%) !important;
    -webkit-backdrop-filter: blur(7px) !important;
    backdrop-filter: blur(7px) !important;
}
:global(.payments-modal-form),
:global(.payments-modal-card) {
    position: relative;
    display: flex !important;
    flex: 0 1 auto;
    flex-direction: column !important;
    width: min(760px, 100%) !important;
    max-width: 760px !important;
    max-height: calc(100dvh - 40px) !important;
    min-height: 0 !important;
    overflow: hidden !important;
    padding: 0 !important;
    border: 1px solid #dfe5ef !important;
    border-radius: 16px !important;
    background: #ffffff !important;
    background-color: #ffffff !important;
    background-image: none !important;
    opacity: 1 !important;
    color: #172033 !important;
    box-shadow: 0 24px 80px rgb(2 6 23 / 22%) !important;
    isolation: isolate;
}
:global(.payments-modal-form > div:first-child),
:global(.payments-modal-card > div:first-child) {
    display: flex !important;
    flex: 0 0 auto !important;
    align-items: flex-start !important;
    justify-content: space-between !important;
    gap: 12px !important;
    padding: 18px 22px 14px !important;
    border-bottom: 1px solid #e8edf4 !important;
    background: linear-gradient(115deg, #ffffff 0%, #f8fbff 100%) !important;
}
:global(.payments-modal-form h2),
:global(.payments-modal-card h2) {
    margin: 0 !important;
    color: #172033 !important;
    font-size: 20px !important;
    font-weight: 750 !important;
    letter-spacing: -.025em !important;
    line-height: 1.25 !important;
}
:global(.payments-modal-form > div:first-child p),
:global(.payments-modal-card > div:first-child p) {
    margin-top: 5px !important;
    color: #788397 !important;
    font-size: 12px !important;
    line-height: 1.5 !important;
}
:global(.payments-modal-close) {
    display: grid !important;
    flex: 0 0 36px !important;
    place-items: center !important;
    width: 36px !important;
    height: 36px !important;
    min-height: 36px !important;
    padding: 0 !important;
    border: 1px solid #e2e8f0 !important;
    border-radius: 10px !important;
    background: #ffffff !important;
    color: #788397 !important;
    cursor: pointer;
    transition: background 150ms ease, color 150ms ease, border-color 150ms ease, transform 150ms ease;
}
:global(.payments-modal-close:hover) {
    transform: rotate(3deg);
    border-color: #cbd5e1 !important;
    background: #f1f5f9 !important;
    color: #3159c9 !important;
}
:global(.payments-modal-close:focus-visible) {
    outline: 3px solid rgb(49 89 201 / 18%) !important;
    outline-offset: 2px;
}
:global(.payments-modal-form > div:nth-child(2)),
:global(.payments-modal-card > div:nth-child(2)) {
    flex: 1 1 auto !important;
    min-height: 0 !important;
    overflow-y: auto !important;
    overflow-x: hidden !important;
    overscroll-behavior: contain;
    padding: 20px 22px !important;
    background: #ffffff !important;
    scrollbar-color: #cbd5e1 transparent;
    scrollbar-width: thin;
}
:global(.payments-modal-form > div:last-child),
:global(.payments-modal-card > div:last-child) {
    display: flex !important;
    flex: 0 0 auto !important;
    align-items: center !important;
    justify-content: flex-end !important;
    gap: 9px !important;
    margin: 0 !important;
    padding: 12px 22px !important;
    border-top: 1px solid #e8edf4 !important;
    background: #ffffff !important;
}
:global(.payments-modal-form input:not([type="checkbox"]):not([type="radio"])),
:global(.payments-modal-form select),
:global(.payments-modal-form textarea),
:global(.payments-modal-card input:not([type="checkbox"]):not([type="radio"])),
:global(.payments-modal-card select),
:global(.payments-modal-card textarea) {
    background-color: #ffffff !important;
    color: #172033 !important;
}
:global(.dark .payments-modal-form),
:global(.dark .payments-modal-card) {
    border-color: #2b3b44 !important;
    background: #111b24 !important;
    color: #e7eef1 !important;
}
:global(.dark .payments-modal-form > div:first-child),
:global(.dark .payments-modal-card > div:first-child),
:global(.dark .payments-modal-form > div:last-child),
:global(.dark .payments-modal-card > div:last-child) {
    border-color: #2b3b44 !important;
    background: #14212a !important;
}
:global(.dark .payments-modal-form > div:nth-child(2)),
:global(.dark .payments-modal-card > div:nth-child(2)) {
    background: #111b24 !important;
}
:global(.dark .payments-modal-form h2),
:global(.dark .payments-modal-card h2),
:global(.dark .payments-modal-form label),
:global(.dark .payments-modal-card label) {
    color: #e7eef1 !important;
}
:global(.dark .payments-modal-form > div:first-child p),
:global(.dark .payments-modal-card > div:first-child p) {
    color: #9aabb2 !important;
}
:global(.dark .payments-modal-close) {
    border-color: #34464e !important;
    background: #1a2932 !important;
    color: #a9b8bd !important;
}
@media (max-width: 680px) {
    :global(.payments-modal-overlay) {
        align-items: center !important;
        padding: 10px !important;
    }
    :global(.payments-modal-form),
    :global(.payments-modal-card) {
        width: 100% !important;
        max-width: 100% !important;
        max-height: calc(100dvh - 20px) !important;
        border-radius: 15px !important;
    }
    :global(.payments-modal-form > div:first-child),
    :global(.payments-modal-card > div:first-child) {
        padding: 14px 15px !important;
    }
    :global(.payments-modal-form > div:nth-child(2)),
    :global(.payments-modal-card > div:nth-child(2)) {
        padding: 15px !important;
    }
    :global(.payments-modal-form > div:last-child),
    :global(.payments-modal-card > div:last-child) {
        flex-wrap: wrap;
        padding: 11px 14px calc(11px + env(safe-area-inset-bottom)) !important;
    }
}
@media (prefers-reduced-motion: reduce) {
    :global(.payments-modal-form *),
    :global(.payments-modal-card *) {
        transition: none !important;
        animation: none !important;
    }
}

</style>

