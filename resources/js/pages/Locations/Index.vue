<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import ErpLayout from '@/layouts/ErpLayout.vue';
import Icon from '@/components/dashboard/Icon.vue';
import Swal from 'sweetalert2';

const locationsToast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4200,
    timerProgressBar: true,
    customClass: { popup: 'madina-settings-toast' },
});

interface Props {
    userName?: string;
    userEmail?: string;
}

const props = withDefaults(defineProps<Props>(), {
    userName: '',
    userEmail: '',
});

type LocationType =
    | 'head_office'
    | 'branch'
    | 'store'
    | 'warehouse'
    | 'distribution_hub'
    | 'service_center'
    | 'factory'
    | 'other';

type BusinessHoursDay = {
    enabled: boolean;
    open: string | null;
    close: string | null;
};

type BusinessHours = Record<string, BusinessHoursDay>;

type Location = {
    id: number;
    name: string;
    code: string;
    type: LocationType;
    is_active: boolean;
    is_primary: boolean;
    country_code: string;
    division: string | null;
    district: string | null;
    postal_code: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    business_hours: BusinessHours | null;
    metadata: Record<string, unknown> | null;
    created_at: string;
    updated_at: string;
};

type ApiPayload<T> = {
    data?: T;
    message?: string;
    errors?: Record<string, string[]>;
};

type ValidationErrors = Record<string, string>;

type LocationForm = {
    name: string;
    code: string;
    type: LocationType;
    is_active: boolean;
    is_primary: boolean;
    country_code: string;
    division: string;
    district: string;
    postal_code: string;
    address: string;
    phone: string;
    email: string;
    business_hours: BusinessHours;
};

type ModalMode = 'create' | 'edit';

const locationTypes: Array<{
    value: LocationType;
    label: string;
    description: string;
    icon: string;
}> = [
    {
        value: 'head_office',
        label: 'Head Office',
        description: 'Primary corporate or administrative headquarters.',
        icon: 'building-complex',
    },
    {
        value: 'branch',
        label: 'Branch Office',
        description: 'Operational business branch office.',
        icon: 'map-pin-house',
    },
    {
        value: 'warehouse',
        label: 'Warehouse',
        description: 'Inventory storage and handling facility.',
        icon: 'shelving-unit',
    },
    {
        value: 'distribution_hub',
        label: 'Distribution Hub',
        description: 'Distribution, fulfillment and logistics hub.',
        icon: 'map-pin-house',
    },
    {
        value: 'service_center',
        label: 'Service Center',
        description: 'Customer service, repair or support facility.',
        icon: 'house-cog',
    },
    {
        value: 'factory',
        label: 'Factory',
        description: 'Manufacturing or production facility.',
        icon: 'factory',
    },
    {
        value: 'other',
        label: 'Other',
        description: 'Other approved operational location.',
        icon: 'map-pin',
    },
];

const countries = [
    { value: 'BD', label: 'Bangladesh' },
    { value: 'IN', label: 'India' },
    { value: 'AE', label: 'United Arab Emirates' },
    { value: 'SA', label: 'Saudi Arabia' },
    { value: 'SG', label: 'Singapore' },
    { value: 'MY', label: 'Malaysia' },
    { value: 'GB', label: 'United Kingdom' },
    { value: 'US', label: 'United States' },
];

const divisions = [
    'Barishal',
    'Chattogram',
    'Dhaka',
    'Khulna',
    'Mymensingh',
    'Rajshahi',
    'Rangpur',
    'Sylhet',
];

const districtsByDivision: Record<string, string[]> = {
    Barishal: [
        'Barguna',
        'Barishal',
        'Bhola',
        'Jhalokati',
        'Patuakhali',
        'Pirojpur',
    ],
    Chattogram: [
        'Bandarban',
        'Brahmanbaria',
        'Chandpur',
        'Chattogram',
        'Cox’s Bazar',
        'Cumilla',
        'Feni',
        'Khagrachhari',
        'Lakshmipur',
        'Noakhali',
        'Rangamati',
    ],
    Dhaka: [
        'Dhaka',
        'Faridpur',
        'Gazipur',
        'Gopalganj',
        'Kishoreganj',
        'Madaripur',
        'Manikganj',
        'Munshiganj',
        'Narayanganj',
        'Narsingdi',
        'Rajbari',
        'Shariatpur',
        'Tangail',
    ],
    Khulna: [
        'Bagerhat',
        'Chuadanga',
        'Jashore',
        'Jhenaidah',
        'Khulna',
        'Kushtia',
        'Magura',
        'Meherpur',
        'Narail',
        'Satkhira',
    ],
    Mymensingh: ['Jamalpur', 'Mymensingh', 'Netrokona', 'Sherpur'],
    Rajshahi: [
        'Bogura',
        'Joypurhat',
        'Naogaon',
        'Natore',
        'Chapainawabganj',
        'Pabna',
        'Rajshahi',
        'Sirajganj',
    ],
    Rangpur: [
        'Dinajpur',
        'Gaibandha',
        'Kurigram',
        'Lalmonirhat',
        'Nilphamari',
        'Panchagarh',
        'Rangpur',
        'Thakurgaon',
    ],
    Sylhet: ['Habiganj', 'Moulvibazar', 'Sunamganj', 'Sylhet'],
};

const days = [
    { key: 'saturday', label: 'Saturday' },
    { key: 'sunday', label: 'Sunday' },
    { key: 'monday', label: 'Monday' },
    { key: 'tuesday', label: 'Tuesday' },
    { key: 'wednesday', label: 'Wednesday' },
    { key: 'thursday', label: 'Thursday' },
    { key: 'friday', label: 'Friday' },
];

function emptyBusinessHours(): BusinessHours {
    return Object.fromEntries(
        days.map((day) => [
            day.key,
            {
                enabled: true,
                open: '09:00',
                close: '18:00',
            },
        ]),
    ) as BusinessHours;
}

function emptyForm(): LocationForm {
    return {
        name: '',
        code: '',
        type: 'head_office',
        is_active: true,
        is_primary: false,
        country_code: 'BD',
        division: 'Dhaka',
        district: 'Dhaka',
        postal_code: '',
        address: '',
        phone: '',
        email: '',
        business_hours: emptyBusinessHours(),
    };
}

const locations = ref<Location[]>([]);
const isLoading = ref(false);
const isSaving = ref(false);
const isChangingStatus = ref<number | null>(null);

const search = ref('');
const typeFilter = ref<'all' | LocationType>('all');
const statusFilter = ref<'all' | 'active' | 'inactive'>('all');
const sortBy = ref<'name' | 'newest' | 'oldest' | 'type'>('newest');
const currentPage = ref(1);
const pageSize = ref(10);

const showModal = ref(false);
const modalMode = ref<ModalMode>('create');
const editingLocation = ref<Location | null>(null);

const form = reactive<LocationForm>(emptyForm());

const validationErrors = ref<ValidationErrors>({});
const operationMessage = ref('');
const operationMessageType = ref<'success' | 'error' | 'info'>('info');

const districts = computed(() => {
    return districtsByDivision[form.division] ?? [];
});

const filteredLocations = computed(() => {
    const query = search.value.trim().toLowerCase();

    return locations.value.filter((location) => {
        const searchableText = [
            location.name,
            location.code,
            location.type,
            location.division ?? '',
            location.district ?? '',
            location.address ?? '',
            location.phone ?? '',
            location.email ?? '',
        ]
            .join(' ')
            .toLowerCase();

        const matchesSearch =
            query.length === 0 || searchableText.includes(query);

        const matchesType =
            typeFilter.value === 'all' || location.type === typeFilter.value;

        const matchesStatus =
            statusFilter.value === 'all' ||
            (statusFilter.value === 'active' && location.is_active) ||
            (statusFilter.value === 'inactive' && !location.is_active);

        return matchesSearch && matchesType && matchesStatus;
    }).sort((a, b) => {
        if (sortBy.value === 'name') return a.name.localeCompare(b.name);
        if (sortBy.value === 'type') return locationTypeLabel(a.type).localeCompare(locationTypeLabel(b.type));
        const aDate = new Date(a.created_at).getTime() || 0;
        const bDate = new Date(b.created_at).getTime() || 0;
        return sortBy.value === 'oldest' ? aDate - bDate : bDate - aDate;
    });
});

const totalPages = computed(() => Math.max(1, Math.ceil(filteredLocations.value.length / pageSize.value)));
const paginatedLocations = computed(() => {
    const start = (currentPage.value - 1) * pageSize.value;
    return filteredLocations.value.slice(start, start + pageSize.value);
});
const firstVisible = computed(() => filteredLocations.value.length ? (currentPage.value - 1) * pageSize.value + 1 : 0);
const lastVisible = computed(() => Math.min(currentPage.value * pageSize.value, filteredLocations.value.length));

watch([search, typeFilter, statusFilter, sortBy, pageSize], () => { currentPage.value = 1; });
watch(totalPages, (pages) => { if (currentPage.value > pages) currentPage.value = pages; });

const totalLocations = computed(() => locations.value.length);

const activeLocations = computed(
    () => locations.value.filter((location) => location.is_active).length,
);

const inactiveLocations = computed(
    () => locations.value.filter((location) => !location.is_active).length,
);

const primaryLocations = computed(
    () => locations.value.filter((location) => location.is_primary).length,
);

const warehouseLocations = computed(
    () =>
        locations.value.filter(
            (location) =>
                location.type === 'warehouse' ||
                location.type === 'distribution_hub',
        ).length,
);

const modalTitle = computed(() =>
    modalMode.value === 'create' ? 'Create Location' : 'Edit Location',
);

const modalDescription = computed(() =>
    modalMode.value === 'create'
        ? 'Create a new head office, branch, warehouse, hub, service center, factory or other location.'
        : 'Update the location profile and operational configuration.',
);

const submitLabel = computed(() =>
    modalMode.value === 'create' ? 'Create Location' : 'Save Changes',
);

const modalProgress = computed(() => {
    const fields = [
        form.name,
        form.code,
        form.type,
        form.country_code,
        form.division,
        form.district,
        form.address,
        form.phone,
        form.email,
    ];

    const completed = fields.filter(
        (value) => String(value ?? '').trim().length > 0,
    ).length;

    return Math.round((completed / fields.length) * 100);
});

function locationTypeLabel(type: LocationType): string {
    return locationTypes.find((item) => item.value === type)?.label ?? 'Other';
}

function locationTypeIcon(type: LocationType): string {
    return locationTypes.find((item) => item.value === type)?.icon ?? 'map-pin';
}

function countryLabel(code: string): string {
    return countries.find((country) => country.value === code)?.label ?? code;
}

function showSuccess(message: string): void {
    operationMessageType.value = 'success';
    operationMessage.value = message;
    void locationsToast.fire({ icon: 'success', title: message });
}

function showError(message: string): void {
    operationMessageType.value = 'error';
    operationMessage.value = message;
    void locationsToast.fire({ icon: 'error', title: message });
}

function clearMessage(): void {
    operationMessage.value = '';
}

function csrfHeaders(): Record<string, string> {
    const token = document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content');

    return {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(token
            ? {
                  'X-CSRF-TOKEN': token,
              }
            : {}),
    };
}

async function readJsonResponse<T>(response: Response): Promise<ApiPayload<T>> {
    const contentType = response.headers.get('content-type') ?? '';

    if (!contentType.includes('application/json')) {
        return {};
    }

    return (await response.json()) as ApiPayload<T>;
}

function errorMessage(error: unknown, fallback: string): string {
    if (error instanceof Error && error.message.trim()) {
        return error.message;
    }

    return fallback;
}

function validationMessage(
    errors: Record<string, string[]> | undefined,
): string {
    if (!errors) {
        return '';
    }

    const firstKey = Object.keys(errors)[0];

    if (!firstKey) {
        return '';
    }

    return errors[firstKey]?.[0] ?? '';
}

function resetForm(): void {
    Object.assign(form, emptyForm());
    validationErrors.value = {};
}

function openCreateModal(): void {
    modalMode.value = 'create';
    editingLocation.value = null;
    resetForm();
    clearMessage();
    showModal.value = true;
}

function openShowPage(location: Location): void {
    router.get(`/backend/locations/${location.id}`);
}

function openEditModal(location: Location): void {
    modalMode.value = 'edit';
    editingLocation.value = location;

    Object.assign(form, {
        name: location.name,
        code: location.code,
        type: location.type,
        is_active: location.is_active,
        is_primary: location.is_primary,
        country_code: location.country_code || 'BD',
        division: location.division || 'Dhaka',
        district:
            location.district ||
            districtsByDivision[location.division || 'Dhaka']?.[0] ||
            '',
        postal_code: location.postal_code || '',
        address: location.address || '',
        phone: location.phone || '',
        email: location.email || '',
        business_hours:
            location.business_hours &&
            Object.keys(location.business_hours).length > 0
                ? location.business_hours
                : emptyBusinessHours(),
    });

    validationErrors.value = {};
    clearMessage();
    showModal.value = true;
}

function closeModal(): void {
    if (isSaving.value) {
        return;
    }

    showModal.value = false;
    editingLocation.value = null;
    validationErrors.value = {};
}

function forceCloseModal(): void {
    showModal.value = false;
    editingLocation.value = null;
    validationErrors.value = {};
}

function setFieldError(field: string, message: string): void {
    validationErrors.value[field] = message;
}

function validateForm(): boolean {
    validationErrors.value = {};

    if (!form.name.trim()) {
        setFieldError('name', 'The location name is required.');
    }

    if (!form.code.trim()) {
        setFieldError('code', 'The location code is required.');
    } else if (!/^[A-Za-z0-9][A-Za-z0-9_-]*$/.test(form.code.trim())) {
        setFieldError(
            'code',
            'Use letters, numbers, hyphens or underscores only.',
        );
    }

    if (!form.country_code.trim()) {
        setFieldError('country_code', 'Country is required.');
    }

    if (
        form.country_code.toUpperCase() === 'BD' &&
        form.postal_code &&
        !/^\d{4}$/.test(form.postal_code.trim())
    ) {
        setFieldError(
            'postal_code',
            'Bangladesh postal code must contain exactly 4 digits.',
        );
    }

    if (form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email.trim())) {
        setFieldError('email', 'Enter a valid email address.');
    }

    for (const day of days) {
        const schedule = form.business_hours[day.key];

        if (!schedule?.enabled) {
            continue;
        }

        if (!schedule.open || !schedule.close) {
            setFieldError(
                `business_hours.${day.key}`,
                'Opening and closing times are required.',
            );

            continue;
        }

        if (schedule.close <= schedule.open) {
            setFieldError(
                `business_hours.${day.key}`,
                'Closing time must be later than opening time.',
            );
        }
    }

    return Object.keys(validationErrors.value).length === 0;
}

function handleDivisionChange(): void {
    const availableDistricts = districtsByDivision[form.division] ?? [];

    if (!availableDistricts.includes(form.district)) {
        form.district = availableDistricts[0] ?? '';
    }
}

function formatLocationAddress(location: Location): string {
    return [
        location.district,
        location.division,
        countryLabel(location.country_code),
    ]
        .filter(Boolean)
        .join(', ');
}

async function fetchLocations(): Promise<boolean> {
    isLoading.value = true;
    clearMessage();

    try {
        const response = await fetch('/api/v1/backend/locations', {
            method: 'GET',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            credentials: 'same-origin',
        });

        const payload = await readJsonResponse<Location[]>(response);

        if (!response.ok) {
            throw new Error(
                payload.message ??
                    `Unable to load locations. HTTP ${response.status}.`,
            );
        }

        locations.value = Array.isArray(payload.data) ? payload.data : [];

        return true;
    } catch (error) {
        showError(
            errorMessage(error, 'Unable to load locations. Please try again.'),
        );

        return false;
    } finally {
        isLoading.value = false;
    }
}

async function saveLocation(): Promise<void> {
    if (isSaving.value) {
        return;
    }

    if (!validateForm()) {
        showError('Please review the highlighted fields.');

        return;
    }

    isSaving.value = true;
    clearMessage();

    try {
        const isEdit =
            modalMode.value === 'edit' && editingLocation.value !== null;

        const url = isEdit
            ? `/api/v1/backend/locations/${editingLocation.value!.id}`
            : '/api/v1/backend/locations';

        const method = isEdit ? 'PUT' : 'POST';

        const response = await fetch(url, {
            method,
            headers: csrfHeaders(),
            credentials: 'same-origin',
            body: JSON.stringify({
                name: form.name.trim(),
                code: form.code.trim().toUpperCase(),
                type: form.type,
                is_active: form.is_active,
                is_primary: form.is_primary,
                country_code: form.country_code.trim().toUpperCase(),
                division: form.division.trim() || null,
                district: form.district.trim() || null,
                postal_code: form.postal_code.trim() || null,
                address: form.address.trim() || null,
                phone: form.phone.trim() || null,
                email: form.email.trim() || null,
                business_hours: form.business_hours,
            }),
        });

        const payload = await readJsonResponse<Location>(response);

        if (!response.ok) {
            const firstValidationError = validationMessage(payload.errors);

            if (payload.errors && Object.keys(payload.errors).length > 0) {
                validationErrors.value = Object.fromEntries(
                    Object.entries(payload.errors).map(([key, messages]) => [
                        key,
                        messages[0] ?? 'Invalid value.',
                    ]),
                );
            }

            throw new Error(
                firstValidationError ||
                    payload.message ||
                    `Unable to save location. HTTP ${response.status}.`,
            );
        }

        const refreshed = await fetchLocations();

        if (!refreshed) {
            return;
        }

        forceCloseModal();

        if (!isEdit) {
            showSuccess('Location created successfully.');
            return;
        }

        showSuccess('Location updated successfully.');
    } catch (error) {
        showError(
            errorMessage(
                error,
                'Unable to save location. Please review the form.',
            ),
        );
    } finally {
        isSaving.value = false;
    }
}

async function changeStatus(location: Location): Promise<void> {
    if (isChangingStatus.value !== null) {
        return;
    }

    const action = location.is_active ? 'deactivate' : 'activate';

    if (action === 'deactivate' && location.is_primary) {
        showError(
            'The primary location cannot be deactivated. Assign another primary location first.',
        );

        return;
    }

    isChangingStatus.value = location.id;

    clearMessage();

    try {
        const response = await fetch(
            `/api/v1/backend/locations/${location.id}/${action}`,
            {
                method: 'PATCH',
                headers: csrfHeaders(),
                credentials: 'same-origin',
            },
        );

        const payload = await readJsonResponse<Location>(response);

        if (!response.ok) {
            throw new Error(
                payload.message ??
                    `Unable to ${action} location. HTTP ${response.status}.`,
            );
        }

        const refreshed = await fetchLocations();

        if (!refreshed) {
            return;
        }

        showSuccess(
            action === 'activate'
                ? 'Location activated successfully.'
                : 'Location deactivated successfully.',
        );
    } catch (error) {
        showError(errorMessage(error, `Unable to ${action} location.`));
    } finally {
        isChangingStatus.value = null;
    }
}

function clearFilters(): void {
    search.value = '';
    typeFilter.value = 'all';
    statusFilter.value = 'all';
    sortBy.value = 'newest';
    currentPage.value = 1;
}

function exportLocationsCsv(): void {
    const columns: Array<{ key: keyof Location; label: string }> = [
        { key: 'name', label: 'Location' },
        { key: 'code', label: 'Code' },
        { key: 'type', label: 'Type' },
        { key: 'district', label: 'District' },
        { key: 'division', label: 'Division' },
        { key: 'country_code', label: 'Country' },
        { key: 'address', label: 'Address' },
        { key: 'phone', label: 'Phone' },
        { key: 'email', label: 'Email' },
        { key: 'is_active', label: 'Status' },
        { key: 'is_primary', label: 'Primary' },
    ];
    const escapeCsv = (value: unknown) => `"${String(value ?? '').replace(/"/g, '""')}"`;
    const rows = [
        columns.map((column) => escapeCsv(column.label)).join(','),
        ...filteredLocations.value.map((location) => columns.map((column) => {
            const value = column.key === 'type' ? locationTypeLabel(location.type)
                : column.key === 'country_code' ? countryLabel(location.country_code)
                : column.key === 'is_active' ? (location.is_active ? 'Active' : 'Inactive')
                : column.key === 'is_primary' ? (location.is_primary ? 'Yes' : 'No')
                : location[column.key];
            return escapeCsv(value);
        }).join(',')),
    ];
    const blob = new Blob([`\uFEFF${rows.join('\r\n')}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = `madina-locations-${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(anchor);
    anchor.click();
    anchor.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && showModal.value && !isSaving.value) {
        closeModal();
    }
}

onMounted(() => {
    void fetchLocations();

    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <Head title="Locations" />

    <ErpLayout :user-name="props.userName" :user-email="props.userEmail">
        <div class="locations-page order-master-page">
            <header class="page-header">
                <div class="page-heading">
                    <div class="breadcrumb">
                        <span>Settings</span>

                        <Icon name="chevron-right" :size="12" />

                        <strong> Locations </strong>
                    </div>

                    <div class="title-row">
                        <div class="page-title-icon" aria-hidden="true">
                            <Icon name="map-pin" :size="21" />
                        </div>

                        <div>
                            <h1>Locations</h1>

                            <p>
                                Manage branches, warehouses and operational
                                locations across your business.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="page-header-actions">
                    <button
                        class="access-btn access-btn-primary"
                        type="button"
                        @click="openCreateModal"
                    >
                        <Icon name="plus" :size="15" />

                        Add Location
                    </button>
                </div>
            </header>

            <div
                v-if="operationMessage"
                class="operation-message"
                :class="operationMessageType"
                role="status"
            >
                <Icon
                    :name="
                        operationMessageType === 'success'
                            ? 'check'
                            : operationMessageType === 'error'
                              ? 'close'
                              : 'settings'
                    "
                    :size="14"
                />

                <span>
                    {{ operationMessage }}
                </span>

                <button
                    type="button"
                    aria-label="Dismiss message"
                    @click="clearMessage"
                >
                    <Icon name="close" :size="13" />
                </button>
            </div>

            <section class="stat-grid" aria-label="Location statistics">
                <article class="stat-card">
                    <div class="stat-icon">
                        <Icon name="map-pin" :size="17" />
                    </div>

                    <div>
                        <span> Total Locations </span>

                        <strong>
                            {{ totalLocations }}
                        </strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon success">
                        <Icon name="check" :size="17" />
                    </div>

                    <div>
                        <span>Active</span>

                        <strong>
                            {{ activeLocations }}
                        </strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon warning">
                        <Icon name="shield-x" :size="17" :stroke-width="1.8" />
                    </div>

                    <div>
                        <span> Inactive </span>

                        <strong>
                            {{ inactiveLocations }}
                        </strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon primary">
                        <Icon name="map-pin" :size="17" />
                    </div>

                    <div>
                        <span>Primary</span>

                        <strong>
                            {{ primaryLocations }}
                        </strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon">
                        <Icon
                            name="building-warehouse"
                            :size="17"
                            :stroke-width="1.8"
                        />
                    </div>

                    <div>
                        <span> Storage &amp; Hubs </span>

                        <strong>
                            {{ warehouseLocations }}
                        </strong>
                    </div>
                </article>
            </section>

            <section class="content-card location-directory-card" aria-label="Location directory">
                <div class="directory-heading">
                    <div class="directory-heading-copy">
                        <div class="directory-heading-icon">
                            <Icon name="building" :size="17" />
                        </div>
                        <div>
                            <h2>Location directory</h2>
                            <p>Browse, search and manage every registered business location.</p>
                        </div>
                    </div>
                    <div class="directory-count">
                        <span class="directory-count-dot"></span>
                        {{ totalLocations }} {{ totalLocations === 1 ? 'location' : 'locations' }} registered
                    </div>
                </div>

                <div class="toolbar">
                    <label class="search-box">
                        <Icon name="search" :size="14" />

                        <input
                            v-model="search"
                            type="search"
                            placeholder="Search locations..."
                            aria-label="Search locations"
                        />
                    </label>

                    <div class="toolbar-actions">
                        <select
                            v-model="typeFilter"
                            class="filter-control"
                            aria-label="Filter location type"
                        >
                            <option value="all">All Types</option>

                            <option
                                v-for="type in locationTypes"
                                :key="type.value"
                                :value="type.value"
                            >
                                {{ type.label }}
                            </option>
                        </select>

                        <select
                            v-model="statusFilter"
                            class="filter-control"
                            aria-label="Filter location status"
                        >
                            <option value="all">All Status</option>

                            <option value="active">Active</option>

                            <option value="inactive">Inactive</option>
                        </select>

                        <select v-model="sortBy" class="filter-control sort-control" aria-label="Sort locations">
                            <option value="newest">Newest first</option>
                            <option value="oldest">Oldest first</option>
                            <option value="name">Name A–Z</option>
                            <option value="type">Location type</option>
                        </select>

                        <button
                            class="access-btn export-btn"
                            type="button"
                            :disabled="filteredLocations.length === 0"
                            @click="exportLocationsCsv"
                        >
                            <Icon name="download" :size="14" />
                            Export CSV
                        </button>

                        <button
                            class="access-btn refresh-btn"
                            type="button"
                            :disabled="isLoading"
                            @click="fetchLocations"
                        >
                            <Icon name="refresh" :size="14" />

                            Refresh
                        </button>
                    </div>
                </div>

                <div class="table-meta">
                    <div>
                        <strong>
                            {{ firstVisible }}–{{ lastVisible }} of {{ filteredLocations.length }}
                        </strong>

                        <span>
                            {{
                                filteredLocations.length === 1
                                    ? 'location'
                                    : 'locations'
                            }}
                        </span>
                    </div>

                    <button
                        v-if="
                            search ||
                            typeFilter !== 'all' ||
                            statusFilter !== 'all'
                        "
                        class="toolbar-text-btn"
                        type="button"
                        @click="clearFilters"
                    >
                        Clear filters
                    </button>
                </div>

                <div v-if="isLoading" class="loading-state">
                    <div class="loading-spinner"></div>

                    <span> Loading locations... </span>
                </div>

                <div
                    v-else-if="filteredLocations.length === 0"
                    class="empty-state"
                >
                    <div class="empty-icon">
                        <Icon name="map-pin" :size="22" />
                    </div>

                    <h3>
                        {{
                            totalLocations === 0
                                ? 'No locations yet'
                                : 'No matching locations'
                        }}
                    </h3>

                    <p>
                        {{
                            totalLocations === 0
                                ? 'Create your first business location to start building the operational foundation.'
                                : 'Try changing your search or filter criteria.'
                        }}
                    </p>

                    <button
                        v-if="totalLocations === 0"
                        class="access-btn access-btn-primary empty-action"
                        type="button"
                        @click="openCreateModal"
                    >
                        <Icon name="plus" :size="14" />

                        Add First Location
                    </button>
                </div>

                <div v-else class="location-card-grid" aria-label="Business locations">
                    <article
                        v-for="location in paginatedLocations"
                        :key="location.id"
                        class="location-directory-card"
                        :class="{
                            'is-primary': location.is_primary,
                            'is-inactive': !location.is_active,
                        }"
                    >
                        <div class="location-card-top">
                            <div class="location-card-identity">
                                <div
                                    class="location-avatar"
                                    :class="{ primary: location.is_primary }"
                                >
                                    <Icon
                                        :name="locationTypeIcon(location.type)"
                                        :size="19"
                                    />
                                </div>
                                <div class="location-main">
                                    <div class="location-name-row">
                                        <button
                                            class="location-name-link"
                                            type="button"
                                            title="View location details"
                                            @click.stop.prevent="openShowPage(location)"
                                        >
                                            {{ location.name }}
                                        </button>
                                        <span v-if="location.is_primary" class="primary-badge">
                                            <Icon name="star" :size="10" />
                                            Primary
                                        </span>
                                    </div>
                                    <div class="location-card-code-row">
                                        <span class="location-code">{{ location.code }}</span>
                                        <span class="location-card-separator">·</span>
                                        <span class="type-badge">{{ locationTypeLabel(location.type) }}</span>
                                    </div>
                                </div>
                            </div>

                            <span
                                class="status-badge location-card-status"
                                :class="{
                                    active: location.is_active,
                                    inactive: !location.is_active,
                                }"
                            >
                                <span class="status-indicator"></span>
                                {{ location.is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </div>

                        <div class="location-card-body">
                            <div class="location-card-info-block">
                                <div class="location-card-info-label">
                                    <Icon name="map-pin" :size="13" />
                                    Location address
                                </div>
                                <strong class="location-card-address">
                                    {{ formatLocationAddress(location) || 'Address not specified' }}
                                </strong>
                                <p class="location-card-address-detail">
                                    {{ location.address || 'No operating address has been added yet.' }}
                                </p>
                            </div>

                            <div class="location-card-info-block contact-info-block">
                                <div class="location-card-info-label">
                                    <Icon name="contact" :size="13" />
                                    Contact information
                                </div>
                                <div class="location-card-contact-list">
                                    <span v-if="location.phone" class="location-card-contact-item">
                                        <Icon name="phone" :size="13" />
                                        <span>{{ location.phone }}</span>
                                    </span>
                                    <span v-if="location.email" class="location-card-contact-item">
                                        <Icon name="mail" :size="13" />
                                        <span>{{ location.email }}</span>
                                    </span>
                                    <span v-if="!location.phone && !location.email" class="location-card-no-contact">
                                        No contact information added
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="location-card-footer">
                            <div class="location-card-updated">
                                <Icon name="clock" :size="12" />
                                <span>Updated {{ new Date(location.updated_at).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' }) }}</span>
                            </div>
                            <div class="location-card-actions">
                                <button
                                    class="location-card-action view-action"
                                    type="button"
                                    title="View location details"
                                    :aria-label="`View ${location.name}`"
                                    @click="openShowPage(location)"
                                >
                                    <Icon name="eye" :size="14" />
                                    <span>View</span>
                                </button>
                                <button
                                    class="location-card-action edit-action"
                                    type="button"
                                    :aria-label="`Edit ${location.name}`"
                                    @click="openEditModal(location)"
                                >
                                    <Icon name="edit" :size="14" />
                                    <span>Edit</span>
                                </button>
                                <button
                                    class="location-card-action status-action"
                                    :class="{ danger: location.is_active }"
                                    type="button"
                                    :disabled="isChangingStatus === location.id"
                                    :title="location.is_active ? 'Deactivate location' : 'Activate location'"
                                    :aria-label="`${location.is_active ? 'Deactivate' : 'Activate'} ${location.name}`"
                                    @click="changeStatus(location)"
                                >
                                    <span v-if="isChangingStatus === location.id" class="mini-action-spinner"></span>
                                    <Icon
                                        v-else-if="location.is_active"
                                        name="shield-x"
                                        :size="14"
                                        :stroke-width="1.8"
                                    />
                                    <Icon v-else name="check" :size="14" />
                                    <span>{{ isChangingStatus === location.id ? 'Updating' : (location.is_active ? 'Deactivate' : 'Activate') }}</span>
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
                <div v-if="filteredLocations.length > 0" class="pagination-bar">
                    <div class="pagination-summary">
                        Showing <strong>{{ firstVisible }}–{{ lastVisible }}</strong> of <strong>{{ filteredLocations.length }}</strong> locations
                    </div>
                    <div class="pagination-controls">
                        <label class="page-size-control">
                            <span>Rows</span>
                            <select v-model.number="pageSize" aria-label="Rows per page">
                                <option :value="10">10</option>
                                <option :value="25">25</option>
                                <option :value="50">50</option>
                            </select>
                        </label>
                        <button type="button" class="pagination-btn" :disabled="currentPage <= 1" aria-label="Previous page" @click="currentPage--">
                            <Icon name="chevron-left" :size="14" />
                        </button>
                        <span class="page-indicator">{{ currentPage }} / {{ totalPages }}</span>
                        <button type="button" class="pagination-btn" :disabled="currentPage >= totalPages" aria-label="Next page" @click="currentPage++">
                            <Icon name="chevron-right" :size="14" />
                        </button>
                    </div>
                </div>
            </section>
        </div>

        <Teleport to="body">
            <Transition name="modal">
                <div
                    v-if="showModal"
                    class="modal-backdrop"
                    @mousedown.self="closeModal"
                >
                    <section
                        class="location-modal"
                        role="dialog"
                        aria-modal="true"
                        :aria-label="modalTitle"
                    >
                        <header class="modal-header">
                            <div class="modal-heading">
                                <div class="modal-heading-icon">
                                    <Icon name="map-pin" :size="19" />
                                </div>

                                <div>
                                    <div class="modal-kicker">
                                        Business Location
                                    </div>

                                    <h2>
                                        {{ modalTitle }}
                                    </h2>

                                    <p>
                                        {{ modalDescription }}
                                    </p>
                                </div>
                            </div>

                            <button
                                class="modal-close icon-only-btn"
                                type="button"
                                aria-label="Close"
                                :disabled="isSaving"
                                @click="closeModal"
                            >
                                <Icon name="close" :size="16" />
                            </button>
                        </header>

                        <div class="modal-progress">
                            <div
                                class="modal-progress-bar"
                                :style="{
                                    width: modalProgress + '%',
                                }"
                            ></div>
                        </div>

                        <form class="modal-body" @submit.prevent="saveLocation">
                            <section class="form-section">
                                <div class="section-heading">
                                    <div class="section-icon">
                                        <Icon name="map-pin" :size="15" />
                                    </div>

                                    <div>
                                        <h3>Location Identity</h3>

                                        <p>
                                            Define the location name, code and
                                            operational type.
                                        </p>
                                    </div>
                                </div>

                                <div class="form-grid two">
                                    <label class="field">
                                        <span>
                                            Location Name
                                            <b>*</b>
                                        </span>

                                        <input
                                            v-model="form.name"
                                            type="text"
                                            maxlength="150"
                                            placeholder="e.g. Dhaka Head Office"
                                            :class="{
                                                invalid: validationErrors.name,
                                            }"
                                        />

                                        <small
                                            v-if="validationErrors.name"
                                            class="field-error"
                                        >
                                            {{ validationErrors.name }}
                                        </small>
                                    </label>

                                    <label class="field">
                                        <span>
                                            Location Code
                                            <b>*</b>
                                        </span>

                                        <input
                                            v-model="form.code"
                                            type="text"
                                            maxlength="50"
                                            placeholder="e.g. DHA-HQ"
                                            :class="{
                                                invalid: validationErrors.code,
                                            }"
                                        />

                                        <small
                                            v-if="validationErrors.code"
                                            class="field-error"
                                        >
                                            {{ validationErrors.code }}
                                        </small>
                                    </label>
                                </div>

                                <div class="type-selector">
                                    <div class="field-label">
                                        Location Type
                                        <b>*</b>
                                    </div>

                                    <div class="type-grid">
                                        <button
                                            v-for="type in locationTypes"
                                            :key="type.value"
                                            class="type-card"
                                            :class="{
                                                selected:
                                                    form.type === type.value,
                                            }"
                                            type="button"
                                            @click="form.type = type.value"
                                        >
                                            <span class="type-card-icon">
                                                <Icon
                                                    :name="type.icon"
                                                    :size="17"
                                                />
                                            </span>

                                            <span class="type-card-copy">
                                                <strong>
                                                    {{ type.label }}
                                                </strong>

                                                <small>
                                                    {{ type.description }}
                                                </small>
                                            </span>

                                            <span
                                                v-if="form.type === type.value"
                                                class="type-selected"
                                            >
                                                <Icon name="check" :size="11" />
                                            </span>
                                        </button>
                                    </div>
                                </div>

                                <button
                                    class="primary-location-card"
                                    :class="{
                                        selected: form.is_primary,
                                    }"
                                    type="button"
                                    @click="form.is_primary = !form.is_primary"
                                >
                                    <span class="primary-location-icon">
                                        <Icon name="map-pin" :size="17" />
                                    </span>

                                    <span class="setting-copy">
                                        <strong> Primary Location </strong>

                                        <small>
                                            Use this as the business's primary
                                            operating location.
                                        </small>
                                    </span>

                                    <span
                                        class="switch"
                                        :class="{
                                            on: form.is_primary,
                                        }"
                                        aria-hidden="true"
                                    >
                                        <span></span>
                                    </span>
                                </button>
                            </section>

                            <section class="form-section">
                                <div class="section-heading">
                                    <div class="section-icon">
                                        <Icon name="map-pin" :size="15" />
                                    </div>

                                    <div>
                                        <h3>Address &amp; Contact</h3>

                                        <p>
                                            Define the physical location and
                                            communication details.
                                        </p>
                                    </div>
                                </div>

                                <div class="form-grid three">
                                    <label class="field">
                                        <span> Country </span>

                                        <select v-model="form.country_code">
                                            <option
                                                v-for="country in countries"
                                                :key="country.value"
                                                :value="country.value"
                                            >
                                                {{ country.label }}
                                            </option>
                                        </select>
                                    </label>

                                    <label class="field">
                                        <span> Division </span>

                                        <select
                                            v-model="form.division"
                                            @change="handleDivisionChange"
                                        >
                                            <option
                                                v-for="division in divisions"
                                                :key="division"
                                                :value="division"
                                            >
                                                {{ division }}
                                            </option>
                                        </select>
                                    </label>

                                    <label class="field">
                                        <span> District </span>

                                        <select v-model="form.district">
                                            <option
                                                v-for="district in districts"
                                                :key="district"
                                                :value="district"
                                            >
                                                {{ district }}
                                            </option>
                                        </select>
                                    </label>
                                </div>

                                <div class="form-grid three">
                                    <label class="field">
                                        <span> Postal Code </span>

                                        <input
                                            v-model="form.postal_code"
                                            type="text"
                                            maxlength="20"
                                            placeholder="1205"
                                            :class="{
                                                invalid:
                                                    validationErrors.postal_code,
                                            }"
                                        />

                                        <small
                                            v-if="validationErrors.postal_code"
                                            class="field-error"
                                        >
                                            {{ validationErrors.postal_code }}
                                        </small>
                                    </label>

                                    <label class="field">
                                        <span> Phone </span>

                                        <input
                                            v-model="form.phone"
                                            type="tel"
                                            maxlength="30"
                                            placeholder="+880 1XXXXXXXXX"
                                        />
                                    </label>

                                    <label class="field">
                                        <span> Email </span>

                                        <input
                                            v-model="form.email"
                                            type="email"
                                            maxlength="150"
                                            placeholder="location@company.com"
                                            :class="{
                                                invalid: validationErrors.email,
                                            }"
                                        />

                                        <small
                                            v-if="validationErrors.email"
                                            class="field-error"
                                        >
                                            {{ validationErrors.email }}
                                        </small>
                                    </label>
                                </div>

                                <label class="field">
                                    <span> Operating Address </span>

                                    <textarea
                                        v-model="form.address"
                                        rows="3"
                                        maxlength="5000"
                                        placeholder="House, road, area, landmark..."
                                    ></textarea>
                                </label>
                            </section>

                            <section class="form-section">
                                <div class="section-heading">
                                    <div class="section-icon">
                                        <Icon name="calendar" :size="15" />
                                    </div>

                                    <div>
                                        <h3>Business Hours</h3>

                                        <p>
                                            Configure operating hours for each
                                            day.
                                        </p>
                                    </div>
                                </div>

                                <div class="hours-list">
                                    <div
                                        v-for="day in days"
                                        :key="day.key"
                                        class="hours-row"
                                        :class="{
                                            disabled:
                                                !form.business_hours[day.key]
                                                    .enabled,
                                        }"
                                    >
                                        <div class="hours-day">
                                            <span class="hours-day-icon">
                                                <Icon
                                                    name="calendar"
                                                    :size="13"
                                                />
                                            </span>

                                            <strong>
                                                {{ day.label }}
                                            </strong>
                                        </div>

                                        <button
                                            class="switch small"
                                            :class="{
                                                on: form.business_hours[day.key]
                                                    .enabled,
                                            }"
                                            type="button"
                                            :aria-pressed="
                                                form.business_hours[day.key]
                                                    .enabled
                                            "
                                            @click="
                                                form.business_hours[
                                                    day.key
                                                ].enabled =
                                                    !form.business_hours[
                                                        day.key
                                                    ].enabled
                                            "
                                        >
                                            <span></span>
                                        </button>

                                        <input
                                            v-model="
                                                form.business_hours[day.key]
                                                    .open
                                            "
                                            type="time"
                                            :disabled="
                                                !form.business_hours[day.key]
                                                    .enabled
                                            "
                                        />

                                        <span class="time-separator"> to </span>

                                        <input
                                            v-model="
                                                form.business_hours[day.key]
                                                    .close
                                            "
                                            type="time"
                                            :disabled="
                                                !form.business_hours[day.key]
                                                    .enabled
                                            "
                                        />
                                    </div>
                                </div>
                            </section>

                            <section class="form-section compact">
                                <div class="section-heading">
                                    <div
                                        class="section-icon"
                                        :class="{
                                            active: form.is_active,
                                        }"
                                    >
                                        <component
                                            v-if="form.is_active"
                                            :is="Icon"
                                            name="check"
                                            :size="15"
                                        />
                                        <Icon
                                            v-else
                                            name="shield-x"
                                            :size="15"
                                            :stroke-width="1.8"
                                        />
                                    </div>

                                    <div>
                                        <h3>Operational Status</h3>

                                        <p>
                                            Control whether this location is
                                            currently active.
                                        </p>
                                    </div>
                                </div>

                                <button
                                    class="status-setting-card"
                                    :class="{
                                        selected: form.is_active,
                                    }"
                                    type="button"
                                    @click="form.is_active = !form.is_active"
                                >
                                    <span
                                        class="status-setting-icon"
                                        :class="{
                                            active: form.is_active,
                                        }"
                                    >
                                        <component
                                            v-if="form.is_active"
                                            :is="Icon"
                                            name="check"
                                            :size="16"
                                        />
                                        <Icon
                                            v-else
                                            name="shield-x"
                                            :size="16"
                                            :stroke-width="1.8"
                                        />
                                    </span>

                                    <span class="setting-copy">
                                        <strong>
                                            {{
                                                form.is_active
                                                    ? 'Location Active'
                                                    : 'Location Inactive'
                                            }}
                                        </strong>

                                        <small>
                                            {{
                                                form.is_active
                                                    ? 'This location can participate in normal operations.'
                                                    : 'This location will remain unavailable for normal operations.'
                                            }}
                                        </small>
                                    </span>

                                    <span
                                        class="switch"
                                        :class="{
                                            on: form.is_active,
                                        }"
                                        aria-hidden="true"
                                    >
                                        <span></span>
                                    </span>
                                </button>
                            </section>

                            <div
                                v-if="Object.keys(validationErrors).length > 0"
                                class="modal-validation-summary"
                            >
                                <Icon name="alert" :size="14" />

                                <span>
                                    Please review the highlighted fields before
                                    saving.
                                </span>
                            </div>

                            <footer class="modal-footer">
                                <div class="modal-footer-info">
                                    <span> {{ modalProgress }}% complete </span>

                                    <small>
                                        Required fields are validated
                                        automatically.
                                    </small>
                                </div>

                                <div class="modal-footer-actions">
                                    <button
                                        class="access-btn"
                                        type="button"
                                        :disabled="isSaving"
                                        @click="closeModal"
                                    >
                                        Cancel
                                    </button>

                                    <button
                                        class="access-btn access-btn-primary modal-submit"
                                        type="submit"
                                        :disabled="isSaving"
                                    >
                                        <span
                                            v-if="isSaving"
                                            class="button-spinner"
                                        ></span>

                                        <Icon
                                            v-else
                                            :name="
                                                modalMode === 'create'
                                                    ? 'plus'
                                                    : 'check'
                                            "
                                            :size="14"
                                        />

                                        <span>
                                            {{
                                                isSaving
                                                    ? modalMode === 'create'
                                                        ? 'Creating...'
                                                        : 'Saving...'
                                                    : submitLabel
                                            }}
                                        </span>
                                    </button>
                                </div>
                            </footer>
                        </form>
                    </section>
                </div>
            </Transition>
        </Teleport>
    </ErpLayout>
</template>

<style scoped>
/* ==========================================================================
   PAGE
   ========================================================================== */

.locations-page {
    width: 100%;
    min-width: 0;
    box-sizing: border-box;
    padding: 0;
    color: var(--text-primary);
}

/* ==========================================================================
   HEADER
   ========================================================================== */

.page-header {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 24px;
    margin-bottom: 22px;
}

.page-heading {
    min-width: 0;
}

.breadcrumb {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: var(--text-tertiary);
    font-size: 10px;
    font-weight: 600;
}

.breadcrumb strong {
    color: var(--text-secondary);
    font-weight: 700;
}

.title-row {
    display: flex;
    align-items: center;
    gap: 12px;
}

.page-title-icon {
    width: 42px;
    height: 42px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border: 1px solid color-mix(in srgb, var(--primary) 22%, var(--border));
    border-radius: 12px;
    background: color-mix(in srgb, var(--primary) 10%, var(--surface));
    color: var(--primary);
    box-shadow: 0 8px 22px color-mix(in srgb, var(--primary) 9%, transparent);
}

.title-row h1 {
    margin: 0;
    font-size: 24px;
    line-height: 1.15;
    letter-spacing: -0.025em;
    font-weight: 750;
}

.title-row p {
    margin: 5px 0 0;
    color: var(--text-secondary);
    font-size: 12px;
}

.page-header-actions {
    display: flex;
    align-items: center;
    flex-shrink: 0;
    gap: 8px;
}

/* ==========================================================================
   SHARED BUTTON SYSTEM
   Exact visual direction of Roles & Permissions
   ========================================================================== */

.access-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 38px;
    padding: 0 13px;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 11px;
    font-weight: 650;
    cursor: pointer;
    transition:
        transform 180ms ease,
        border-color 180ms ease,
        background-color 180ms ease,
        color 180ms ease,
        box-shadow 180ms ease;
}

.access-btn:hover:not(:disabled) {
    border-color: var(--border-strong);
    color: var(--text-primary);
    transform: translateY(-1px);
}

.access-btn:focus-visible,
.icon-only-btn:focus-visible,
.toolbar-text-btn:focus-visible {
    outline: 2px solid color-mix(in srgb, var(--primary) 55%, transparent);
    outline-offset: 2px;
}

.access-btn:disabled {
    cursor: not-allowed;
    opacity: 0.5;
}

.access-btn-primary {
    border-color: color-mix(in srgb, var(--primary) 80%, var(--border));
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary) 92%, white),
        var(--primary)
    );
    color: #fff;
    box-shadow: 0 9px 22px color-mix(in srgb, var(--primary) 17%, transparent);
}

.access-btn-primary:hover:not(:disabled) {
    border-color: var(--primary);
    color: #fff;
    box-shadow: 0 12px 26px color-mix(in srgb, var(--primary) 22%, transparent);
}

.access-btn-primary:active:not(:disabled) {
    transform: translateY(0);
}

.refresh-btn {
    min-height: 38px;
}

/* ==========================================================================
   FEEDBACK
   ========================================================================== */

.operation-message {
    display: flex;
    align-items: center;
    gap: 9px;
    margin-bottom: 12px;
    padding: 10px 12px;
    border: 1px solid var(--border);
    border-radius: 10px;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 10px;
    animation: locations-enter 280ms ease both;
}

.operation-message span {
    flex: 1;
}

.operation-message button {
    width: 24px;
    height: 24px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 0;
    background: transparent;
    color: inherit;
    cursor: pointer;
}

.operation-message.success {
    border-color: color-mix(in srgb, var(--success) 28%, var(--border));
    background: color-mix(in srgb, var(--success) 7%, var(--surface));
    color: var(--success);
}

.operation-message.error {
    border-color: color-mix(in srgb, #dc4f4f 28%, var(--border));
    background: color-mix(in srgb, #dc4f4f 7%, var(--surface));
    color: #dc4f4f;
}

.operation-message.info {
    color: var(--text-secondary);
}

/* ==========================================================================
   KPI
   ========================================================================== */

.stat-grid {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}

.stat-card {
    display: flex;
    align-items: center;
    gap: 11px;
    min-height: 78px;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface);
    box-shadow: 0 2px 7px rgba(15, 23, 42, 0.025);
}

.stat-icon {
    width: 39px;
    height: 39px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-secondary);
}

.stat-icon.success {
    color: var(--success);
}

.stat-icon.warning {
    color: #d97706;
}

.stat-icon.primary {
    color: var(--primary);
}

.stat-card span {
    display: block;
    color: var(--text-tertiary);
    font-size: 9px;
    font-weight: 500;
}

.stat-card strong {
    display: block;
    margin-top: 3px;
    color: var(--text-primary);
    font-size: 20px;
    line-height: 1;
    font-weight: 700;
}

/* ==========================================================================
   CONTENT
   ========================================================================== */

.content-card {
    overflow: hidden;
    width: 100%;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--surface);
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.025);
}

.toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 14px;
    border-bottom: 1px solid var(--border);
}

.search-box {
    width: min(410px, 100%);
    height: 38px;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 0 11px;
    box-sizing: border-box;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-tertiary);
}

.search-box:focus-within {
    border-color: color-mix(in srgb, var(--primary) 42%, var(--border));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 7%, transparent);
}

.search-box input {
    width: 100%;
    min-width: 0;
    border: 0;
    outline: 0;
    background: transparent;
    color: var(--text-primary);
    font-size: 10px;
}

.search-box input::placeholder {
    color: var(--text-tertiary);
}

.toolbar-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.filter-control {
    height: 38px;
    min-width: 128px;
    padding: 0 10px;
    border: 1px solid var(--border);
    border-radius: 9px;
    outline: 0;
    background: var(--surface);
    color: var(--text-secondary);
    font-size: 9px;
}

.filter-control:focus {
    border-color: color-mix(in srgb, var(--primary) 42%, var(--border));
}

.table-meta {
    min-height: 42px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 15px;
    border-bottom: 1px solid var(--border);
    color: var(--text-tertiary);
    font-size: 9px;
}

.table-meta > div {
    display: flex;
    align-items: baseline;
    gap: 4px;
}

.table-meta strong {
    color: var(--text-primary);
    font-size: 11px;
}

.toolbar-text-btn {
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--primary);
    font-size: 9px;
    font-weight: 700;
    cursor: pointer;
}

/* ==========================================================================
   EMPTY / LOADING
   ========================================================================== */

.loading-state,
.empty-state {
    min-height: 320px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 35px;
}

.loading-state {
    color: var(--text-secondary);
    font-size: 10px;
}

.loading-spinner,
.button-spinner {
    width: 18px;
    height: 18px;
    border: 2px solid color-mix(in srgb, var(--primary) 18%, transparent);
    border-top-color: var(--primary);
    border-radius: 50%;
    animation: locations-spin 0.8s linear infinite;
}

.button-spinner {
    width: 13px;
    height: 13px;
    border-width: 2px;
    border-top-color: #fff;
}

.empty-icon {
    width: 54px;
    height: 54px;
    display: grid;
    place-items: center;
    margin-bottom: 4px;
    border: 1px solid var(--border);
    border-radius: 11px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-tertiary);
}

.empty-state h3 {
    margin: 0;
    font-size: 13px;
}

.empty-state p {
    max-width: 420px;
    margin: 0;
    color: var(--text-tertiary);
    font-size: 9px;
    line-height: 1.5;
    text-align: center;
}

.empty-action {
    margin-top: 8px;
}

/* ==========================================================================
   TABLE
   ========================================================================== */

.table-wrap {
    width: 100%;
    overflow-x: auto;
}

.locations-table {
    width: 100%;
    min-width: 920px;
    border-collapse: collapse;
}

.locations-table th {
    padding: 11px 14px;
    border-bottom: 1px solid var(--border);
    background: var(--surface-muted, var(--surface));
    color: var(--text-tertiary);
    font-size: 8px;
    font-weight: 700;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.locations-table td {
    padding: 13px 14px;
    border-bottom: 1px solid var(--border);
    vertical-align: middle;
    font-size: 9px;
}

.locations-table tbody tr:last-child td {
    border-bottom: 0;
}

.location-cell {
    display: flex;
    align-items: center;
    gap: 9px;
}

.location-avatar {
    width: 36px;
    height: 36px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border: 1px solid var(--border);
    border-radius: 9px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-secondary);
}

.location-avatar.primary {
    border-color: color-mix(in srgb, var(--primary) 25%, var(--border));
    background: color-mix(in srgb, var(--primary) 9%, var(--surface));
    color: var(--primary);
}

.location-main {
    min-width: 0;
}

.location-name-row {
    display: flex;
    align-items: center;
    gap: 6px;
}

.location-name-row strong {
    color: var(--text-primary);
    font-size: 10px;
    font-weight: 700;
}

.location-name-link {
    padding: 0;
    border: 0;
    background: transparent;
    color: var(--text-primary);
    font: inherit;
    font-weight: 700;
    text-align: left;
    cursor: pointer;
}

.location-code {
    display: block;
    margin-top: 3px;
    color: var(--text-tertiary);
    font-size: 8px;
}

.primary-badge {
    padding: 3px 5px;
    border-radius: 5px;
    background: color-mix(in srgb, var(--primary) 9%, var(--surface));
    color: var(--primary);
    font-size: 7px;
    font-weight: 700;
}

.type-badge,
.status-badge {
    display: inline-flex;
    align-items: center;
    min-height: 23px;
    padding: 0 8px;
    border-radius: 6px;
    font-size: 8px;
    font-weight: 700;
}

.type-badge {
    border: 1px solid var(--border);
    background: var(--surface-muted, var(--surface));
    color: var(--text-secondary);
}

.status-badge.active {
    background: color-mix(in srgb, var(--primary) 9%, var(--surface));
    color: var(--primary);
}

.status-badge.inactive {
    background: rgba(239, 68, 68, 0.07);
    color: #dc2626;
}

.address-cell strong,
.address-cell span,
.contact-cell span {
    display: block;
}

.address-cell strong {
    max-width: 230px;
    overflow: hidden;
    color: var(--text-secondary);
    font-size: 9px;
    font-weight: 600;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.address-cell span {
    max-width: 230px;
    margin-top: 3px;
    overflow: hidden;
    color: var(--text-tertiary);
    font-size: 8px;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.contact-cell {
    display: grid;
    gap: 5px;
}

.contact-cell span {
    display: flex;
    align-items: center;
    gap: 5px;
    color: var(--text-secondary);
    font-size: 8px;
}

.actions-heading {
    text-align: right !important;
}

.row-actions {
    display: flex;
    justify-content: flex-end;
    gap: 5px;
}

.icon-only-btn {
    width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    padding: 0;
    border: 1px solid var(--border);
    border-radius: 7px;
    background: var(--surface);
    color: var(--text-secondary);
    cursor: pointer;
    transition:
        transform 160ms ease,
        border-color 160ms ease,
        color 160ms ease;
}

.icon-only-btn:hover:not(:disabled) {
    border-color: color-mix(in srgb, var(--primary) 28%, var(--border));
    color: var(--primary);
    transform: translateY(-1px);
}

.icon-only-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.status-action.danger:hover:not(:disabled) {
    border-color: rgba(239, 68, 68, 0.22);
    color: #dc2626;
}

/* ==========================================================================
   MODAL
   ========================================================================== */

.modal-backdrop {
    position: fixed;
    inset: 0;
    z-index: 1000;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(5, 12, 20, 0.55);
    backdrop-filter: blur(7px);
}

.location-modal {
    width: min(930px, 100%);
    max-height: min(92vh, 900px);
    overflow: hidden;
    display: flex;
    flex-direction: column;
    border: 1px solid var(--border);
    border-radius: 14px;
    background: var(--surface);
    box-shadow:
        0 30px 90px rgba(0, 0, 0, 0.25),
        0 10px 30px rgba(0, 0, 0, 0.08);
}

.modal-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 18px;
    padding: 18px 20px 15px;
    border-bottom: 1px solid var(--border);
}

.modal-heading {
    display: flex;
    gap: 11px;
}

.modal-heading-icon {
    width: 38px;
    height: 38px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border: 1px solid color-mix(in srgb, var(--primary) 22%, var(--border));
    border-radius: 9px;
    background: color-mix(in srgb, var(--primary) 10%, var(--surface));
    color: var(--primary);
}

.modal-kicker {
    min-height: 15px;
    margin-bottom: 3px;
    color: var(--primary);
    font-size: 8px;
    font-weight: 800;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}

.modal-header h2 {
    margin: 0;
    font-size: 17px;
    line-height: 1.2;
}

.modal-header p {
    margin: 4px 0 0;
    color: var(--text-secondary);
    font-size: 9px;
    line-height: 1.45;
}

.modal-close {
    flex: 0 0 auto;
}

.modal-progress {
    height: 3px;
    background: var(--surface-muted, var(--surface));
}

.modal-progress-bar {
    height: 100%;
    background: linear-gradient(
        135deg,
        color-mix(in srgb, var(--primary) 92%, white),
        var(--primary)
    );
    transition: width 0.2s ease;
}

.modal-body {
    overflow-y: auto;
    min-height: 0;
}

.form-section {
    padding: 18px 20px;
    border-bottom: 1px solid var(--border);
}

.form-section.compact {
    padding-bottom: 17px;
}

.section-heading {
    display: flex;
    align-items: flex-start;
    gap: 9px;
    margin-bottom: 15px;
}

.section-icon {
    width: 31px;
    height: 31px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-secondary);
}

.section-icon.active {
    border-color: color-mix(in srgb, var(--primary) 22%, var(--border));
    background: color-mix(in srgb, var(--primary) 9%, var(--surface));
    color: var(--primary);
}

.section-heading h3 {
    margin: 1px 0 0;
    font-size: 11px;
    font-weight: 800;
}

.section-heading p {
    margin: 3px 0 0;
    color: var(--text-tertiary);
    font-size: 8px;
    line-height: 1.45;
}

.form-grid {
    display: grid;
    gap: 11px;
    margin-bottom: 12px;
}

.form-grid.two {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.form-grid.three {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.field {
    display: block;
    min-width: 0;
}

.field > span,
.field-label {
    display: block;
    margin-bottom: 5px;
    color: var(--text-secondary);
    font-size: 8px;
    font-weight: 700;
}

.field b,
.field-label b {
    color: #dc2626;
}

.field input,
.field select,
.field textarea,
.hours-row input {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid var(--border);
    border-radius: 7px;
    outline: 0;
    background: var(--surface);
    color: var(--text-primary);
    font-family: inherit;
    font-size: 9px;
    transition:
        border-color 150ms ease,
        box-shadow 150ms ease;
}

.field input,
.field select {
    height: 37px;
    padding: 0 10px;
}

.field textarea {
    min-height: 76px;
    padding: 9px 10px;
    resize: vertical;
    line-height: 1.45;
}

.field input:focus,
.field select:focus,
.field textarea:focus,
.hours-row input:focus {
    border-color: color-mix(in srgb, var(--primary) 45%, var(--border));
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--primary) 7%, transparent);
}

.field input.invalid,
.field select.invalid,
.field textarea.invalid {
    border-color: rgba(239, 68, 68, 0.45);
}

.field-error {
    display: block;
    margin-top: 4px;
    color: #dc2626;
    font-size: 7px;
    line-height: 1.35;
}

/* ==========================================================================
   LOCATION TYPE
   ========================================================================== */

.type-selector {
    margin-top: 3px;
}

.type-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 8px;
}

.type-card {
    position: relative;
    min-height: 76px;
    display: flex;
    align-items: flex-start;
    gap: 8px;
    padding: 10px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text-primary);
    text-align: left;
    cursor: pointer;
    transition:
        border-color 150ms ease,
        background 150ms ease,
        transform 150ms ease;
}

.type-card:hover {
    transform: translateY(-1px);
    border-color: color-mix(in srgb, var(--primary) 28%, var(--border));
}

.type-card.selected {
    border-color: color-mix(in srgb, var(--primary) 45%, var(--border));
    background: color-mix(in srgb, var(--primary) 7%, var(--surface));
}

.type-card-icon {
    width: 30px;
    height: 30px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border: 1px solid var(--border);
    border-radius: 7px;
    background: var(--surface);
    color: var(--text-secondary);
}

.type-card.selected .type-card-icon {
    border-color: color-mix(in srgb, var(--primary) 22%, var(--border));
    color: var(--primary);
}

.type-card-copy {
    min-width: 0;
}

.type-card-copy strong,
.type-card-copy small {
    display: block;
}

.type-card-copy strong {
    color: var(--text-primary);
    font-size: 8px;
    font-weight: 800;
}

.type-card-copy small {
    margin-top: 3px;
    color: var(--text-tertiary);
    font-size: 7px;
    line-height: 1.35;
}

.type-selected {
    position: absolute;
    top: 7px;
    right: 7px;
    width: 17px;
    height: 17px;
    display: grid;
    place-items: center;
    border-radius: 50%;
    background: var(--primary);
    color: #fff;
}

/* ==========================================================================
   PRIMARY / STATUS SETTINGS
   ========================================================================== */

.primary-location-card,
.status-setting-card {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    padding: 11px;
    border: 1px solid var(--border);
    border-radius: 8px;
    background: var(--surface);
    color: var(--text-primary);
    text-align: left;
    cursor: pointer;
    transition:
        border-color 160ms ease,
        background-color 160ms ease;
}

.primary-location-card.selected,
.status-setting-card.selected {
    border-color: color-mix(in srgb, var(--primary) 30%, var(--border));
    background: color-mix(in srgb, var(--primary) 7%, var(--surface));
}

.primary-location-icon,
.status-setting-icon {
    width: 34px;
    height: 34px;
    display: grid;
    place-items: center;
    flex: 0 0 auto;
    border-radius: 8px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-secondary);
}

.primary-location-card.selected .primary-location-icon,
.status-setting-icon.active {
    color: var(--primary);
    background: color-mix(in srgb, var(--primary) 9%, var(--surface));
}

.setting-copy {
    flex: 1;
    min-width: 0;
}

.setting-copy strong,
.setting-copy small {
    display: block;
}

.setting-copy strong {
    font-size: 9px;
    font-weight: 800;
}

.setting-copy small {
    margin-top: 3px;
    color: var(--text-tertiary);
    font-size: 7px;
    line-height: 1.4;
}

/* ==========================================================================
   TOGGLE
   ========================================================================== */

.switch {
    position: relative;
    width: 36px;
    height: 20px;
    display: block;
    flex: 0 0 auto;
    padding: 2px;
    box-sizing: border-box;
    border: 0;
    border-radius: 999px;
    background: #cbd5df;
    cursor: pointer;
    transition:
        background-color 160ms ease,
        box-shadow 160ms ease;
}

.switch span {
    display: block;
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: #fff;
    box-shadow:
        0 1px 3px rgba(0, 0, 0, 0.24),
        0 0 0 1px rgba(0, 0, 0, 0.04);
    transition: transform 160ms ease;
}

.switch.on {
    background: var(--primary);
    box-shadow:
        0 0 0 1px color-mix(in srgb, var(--primary) 20%, transparent),
        0 4px 10px color-mix(in srgb, var(--primary) 20%, transparent);
}

.switch.on span {
    transform: translateX(16px);
}

.switch.small {
    width: 32px;
    height: 18px;
    padding: 2px;
}

.switch.small span {
    width: 14px;
    height: 14px;
}

.switch.small.on span {
    transform: translateX(14px);
}

.hours-row.disabled .switch {
    background: #d8dfe6;
    box-shadow: none;
}

/* ==========================================================================
   BUSINESS HOURS
   ========================================================================== */

.hours-list {
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: 8px;
}

.hours-row {
    min-height: 48px;
    display: grid;
    grid-template-columns:
        minmax(125px, 1fr)
        35px
        105px
        24px
        105px;
    align-items: center;
    gap: 8px;
    padding: 7px 10px;
    border-bottom: 1px solid var(--border);
}

.hours-row:last-child {
    border-bottom: 0;
}

.hours-row.disabled {
    opacity: 0.55;
}

.hours-day {
    display: flex;
    align-items: center;
    gap: 7px;
}

.hours-day-icon {
    width: 25px;
    height: 25px;
    display: grid;
    place-items: center;
    border: 1px solid var(--border);
    border-radius: 6px;
    background: var(--surface-muted, var(--surface));
    color: var(--text-tertiary);
}

.hours-day strong {
    font-size: 8px;
}

.hours-row input {
    height: 32px;
    padding: 0 7px;
    font-size: 8px;
}

.time-separator {
    color: var(--text-tertiary);
    font-size: 8px;
    text-align: center;
}

/* ==========================================================================
   MODAL VALIDATION + FOOTER
   ========================================================================== */

.modal-validation-summary {
    display: flex;
    align-items: center;
    gap: 7px;
    margin: 0 20px 14px;
    padding: 9px 10px;
    border: 1px solid rgba(239, 68, 68, 0.18);
    border-radius: 7px;
    background: rgba(239, 68, 68, 0.05);
    color: #dc2626;
    font-size: 8px;
    font-weight: 600;
}

.modal-footer {
    position: sticky;
    bottom: 0;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 20px;
    border-top: 1px solid var(--border);
    background: var(--surface);
    box-shadow: 0 -8px 18px rgba(15, 23, 42, 0.035);
}

.modal-footer-info span,
.modal-footer-info small {
    display: block;
}

.modal-footer-info span {
    color: var(--text-secondary);
    font-size: 8px;
    font-weight: 700;
}

.modal-footer-info small {
    margin-top: 3px;
    color: var(--text-tertiary);
    font-size: 7px;
}

.modal-footer-actions {
    display: flex;
    align-items: center;
    gap: 7px;
}

.modal-submit {
    min-width: 125px;
}

/* ==========================================================================
   ANIMATION
   ========================================================================== */

@keyframes locations-spin {
    to {
        transform: rotate(360deg);
    }
}

@keyframes locations-enter {
    from {
        opacity: 0;
        transform: translateY(-4px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.modal-enter-active,
.modal-leave-active {
    transition: opacity 180ms ease;
}

.modal-enter-active .location-modal,
.modal-leave-active .location-modal {
    transition:
        transform 180ms ease,
        opacity 180ms ease;
}

.modal-enter-from,
.modal-leave-to {
    opacity: 0;
}

.modal-enter-from .location-modal,
.modal-leave-to .location-modal {
    opacity: 0;
    transform: translateY(10px) scale(0.99);
}

/* ==========================================================================
   RESPONSIVE
   ========================================================================== */

@media (max-width: 1080px) {
    .stat-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .type-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 800px) {
    .locations-page {
        padding: 0;
    }

    .page-header {
        align-items: flex-start;
        flex-direction: column;
    }

    .page-header-actions {
        width: 100%;
    }

    .page-header-actions .access-btn {
        width: 100%;
    }

    .stat-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .toolbar {
        align-items: stretch;
        flex-direction: column;
    }

    .search-box {
        width: 100%;
    }

    .toolbar-actions {
        width: 100%;
        flex-wrap: wrap;
    }

    .filter-control,
    .refresh-btn {
        flex: 1;
    }

    .form-grid.three {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .hours-row {
        grid-template-columns:
            minmax(110px, 1fr)
            32px
            1fr
            20px
            1fr;
    }
}

@media (max-width: 620px) {
    .locations-page {
        padding: 12px 10px 20px;
    }

    .stat-grid,
    .form-grid.two,
    .form-grid.three,
    .type-grid {
        grid-template-columns: 1fr;
    }

    .modal-backdrop {
        align-items: flex-end;
        padding: 0;
    }

    .location-modal {
        max-height: 94vh;
        border-radius: 14px 14px 0 0;
    }

    .modal-header,
    .form-section {
        padding-left: 15px;
        padding-right: 15px;
    }

    .hours-row {
        grid-template-columns:
            1fr
            32px;
        gap: 7px;
    }

    .hours-row input {
        width: 100%;
    }

    .time-separator {
        display: none;
    }

    .modal-footer {
        align-items: stretch;
        flex-direction: column;
        padding: 12px 15px;
    }

    .modal-footer-actions {
        width: 100%;
    }

    .modal-footer-actions .access-btn {
        flex: 1;
    }
}

@media (max-width: 440px) {
    .title-row h1 {
        font-size: 21px;
    }

    .stat-grid {
        gap: 8px;
    }

    .stat-card {
        min-height: 68px;
        padding: 10px;
    }

    .stat-icon {
        width: 34px;
        height: 34px;
    }

    .modal-heading-icon {
        width: 34px;
        height: 34px;
    }

    .modal-header h2 {
        font-size: 15px;
    }
}


/* ==========================================================================
   Premium locations directory refinement
   Presentation-only overrides; API, filters, forms and actions are unchanged.
   ========================================================================== */
.locations-page {
    padding-bottom: 28px;
}
.locations-page .page-header {
    align-items: center;
    margin-bottom: 18px;
}
.locations-page .breadcrumb {
    margin-bottom: 8px;
    font-size: 11px;
}
.locations-page .title-row {
    gap: 14px;
}
.locations-page .page-title-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
}
.locations-page .title-row h1 {
    font-size: clamp(22px, 2vw, 27px);
    letter-spacing: -.04em;
}
.locations-page .title-row p {
    font-size: 12px;
    line-height: 1.5;
}
.locations-page .access-btn {
    min-height: 42px;
    padding: 0 15px;
    border-radius: 10px;
    font-size: 11px;
}
.locations-page .stat-grid {
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 11px;
    margin-bottom: 16px;
}
.locations-page .stat-card {
    min-height: 88px;
    gap: 11px;
    padding: 14px;
    border-radius: 14px;
    box-shadow: 0 2px 8px rgb(15 23 42 / 3%);
    transition: transform 180ms ease, box-shadow 180ms ease, border-color 180ms ease;
}
.locations-page .stat-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(in srgb, var(--primary) 24%, var(--border));
    box-shadow: 0 9px 22px rgb(15 23 42 / 6%);
}
.locations-page .stat-icon {
    width: 39px;
    height: 39px;
    border-radius: 11px;
}
.locations-page .stat-card span {
    font-size: 9px;
    letter-spacing: .025em;
}
.locations-page .stat-card strong {
    margin-top: 5px;
    font-size: 20px;
    letter-spacing: -.035em;
}
.locations-page .content-card {
    overflow: hidden;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgb(15 23 42 / 3%);
}
.locations-page .toolbar {
    gap: 12px;
    padding: 15px 16px;
    background: color-mix(in srgb, var(--surface-muted) 55%, var(--surface));
}
.locations-page .search-box {
    min-height: 43px;
    border-radius: 10px;
}
.locations-page .search-box input {
    font-size: 11px;
}
.locations-page .toolbar-actions {
    gap: 8px;
    flex-wrap: wrap;
}
.locations-page .export-btn {
    min-height: 43px; padding: 0 12px; border: 1px solid var(--border);
    border-radius: 10px; background: var(--surface); color: var(--text-secondary);
    font-size: 10px; font-weight: 650;
}
.locations-page .export-btn:hover:not(:disabled) {
    border-color: color-mix(in srgb, var(--primary) 35%, var(--border));
    color: var(--primary); background: color-mix(in srgb, var(--primary) 4%, var(--surface));
}
.locations-page .export-btn:disabled { opacity: .45; cursor: not-allowed; }
.locations-page .filter-control {
    min-height: 43px;
    border-radius: 10px;
    font-size: 10px;
}
.locations-page .table-meta {
    padding: 11px 16px;
    font-size: 10px;
}
.locations-page .table-wrap {
    padding: 0 0 2px;
}
.locations-page .locations-table {
    min-width: 850px;
    border-collapse: separate;
    border-spacing: 0;
}
.locations-page .locations-table th {
    padding: 13px 15px;
    background: var(--surface-muted);
    font-size: 9px;
    letter-spacing: .055em;
}
.locations-page .locations-table td {
    padding: 14px 15px;
    font-size: 10px;
    line-height: 1.45;
}
.locations-page .locations-table tbody tr {
    transition: background-color 160ms ease;
}
.locations-page .locations-table tbody tr:hover {
    background: color-mix(in srgb, var(--primary) 3%, var(--surface));
}
.locations-page .location-cell {
    gap: 10px;
}
.locations-page .location-name-row strong,
.locations-page .location-name-link {
    font-size: 11px;
    font-weight: 750;
}
.locations-page .location-name-row small,
.locations-page .location-code {
    font-size: 9px;
}
.locations-page .pagination-bar {
    display: flex; align-items: center; justify-content: space-between; gap: 12px;
    padding: 12px 16px; border-top: 1px solid var(--border);
    background: color-mix(in srgb, var(--surface-muted) 42%, var(--surface));
}
.locations-page .pagination-summary { color: var(--text-muted); font-size: 10px; }
.locations-page .pagination-summary strong { color: var(--text-primary); font-weight: 700; }
.locations-page .pagination-controls { display: flex; align-items: center; gap: 7px; }
.locations-page .page-size-control { display: flex; align-items: center; gap: 6px; margin-right: 5px; color: var(--text-muted); font-size: 10px; }
.locations-page .page-size-control select { min-height: 31px; padding: 0 7px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); color: var(--text-primary); font-size: 10px; }
.locations-page .pagination-btn { display: grid; place-items: center; width: 31px; height: 31px; border: 1px solid var(--border); border-radius: 8px; background: var(--surface); color: var(--text-secondary); cursor: pointer; transition: .16s ease; }
.locations-page .pagination-btn:hover:not(:disabled) { border-color: color-mix(in srgb, var(--primary) 35%, var(--border)); color: var(--primary); }
.locations-page .pagination-btn:disabled { opacity: .38; cursor: not-allowed; }
.locations-page .page-indicator { min-width: 48px; color: var(--text-secondary); font-size: 10px; font-weight: 700; text-align: center; font-variant-numeric: tabular-nums; }
.locations-page .table-wrap::-webkit-scrollbar {
    height: 9px;
}
.locations-page .table-wrap::-webkit-scrollbar-thumb {
    border: 2px solid var(--surface);
    border-radius: 99px;
    background: color-mix(in srgb, var(--text-muted) 32%, transparent);
}
@media (max-width: 1100px) {
    .locations-page .stat-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 760px) {
    .locations-page .page-header {
        align-items: stretch;
        flex-direction: column;
    }
    .locations-page .page-header-actions,
    .locations-page .page-header-actions .access-btn {
        width: 100%;
    }
    .locations-page .stat-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .locations-page .toolbar {
        align-items: stretch;
        flex-direction: column;
    }
    .locations-page .toolbar-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .locations-page .toolbar-actions .refresh-btn,
    .locations-page .toolbar-actions .export-btn {
        grid-column: 1 / -1;
    }
    .locations-page .pagination-bar { align-items: flex-start; flex-direction: column; }
    .locations-page .pagination-controls { width: 100%; justify-content: flex-end; }
}
@media (max-width: 440px) {
    .locations-page .stat-grid {
        gap: 8px;
    }
    .locations-page .stat-card {
        min-height: 78px;
        padding: 10px;
    }
    .locations-page .stat-icon {
        width: 34px;
        height: 34px;
    }
    .locations-page .stat-card strong {
        font-size: 18px;
    }
}


/* Standard ERP page heading alignment — matches Orders / Products. */
.locations-page .page-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}
.locations-page .page-heading {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    min-width: 0;
}
.locations-page .breadcrumb {
    margin: 0 0 8px;
    line-height: 1.2;
}
.locations-page .title-row {
    display: flex;
    align-items: center;
    gap: 12px;
}
.locations-page .page-title-icon {
    width: 42px;
    height: 42px;
    flex: 0 0 42px;
    border-radius: 12px;
}
.locations-page .title-row h1 {
    font-size: 24px;
    line-height: 1.15;
    letter-spacing: -0.025em;
}
.locations-page .title-row p {
    margin-top: 5px;
    font-size: 12px;
    line-height: 1.5;
}
@media (max-width: 760px) {
    .locations-page .page-header {
        align-items: stretch;
        flex-direction: column;
    }
    .locations-page .page-header-actions,
    .locations-page .page-header-actions .access-btn {
        width: 100%;
    }
}
@media (max-width: 560px) {
    .locations-page .page-title-icon {
        width: 40px;
        height: 40px;
        flex-basis: 40px;
    }
    .locations-page .title-row h1 {
        font-size: 21px;
    }
}


/* Location editor modal: fixed chrome, fluid content and refined surface */
.location-modal {
    width: min(1040px, calc(100vw - 48px));
    max-height: min(92dvh, 980px);
    display: grid;
    grid-template-rows: auto minmax(0, 1fr) auto;
    overflow: hidden;
    border: 1px solid rgba(203, 213, 225, .78);
    border-radius: 22px;
    box-shadow: 0 28px 90px rgba(15, 23, 42, .24);
}
.location-modal .modal-header {
    position: relative;
    z-index: 2;
    background: var(--surface, #fff);
    border-bottom: 1px solid var(--border, #e5eaf0);
}
.location-modal .modal-body {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}
.location-modal .modal-footer {
    position: relative;
    z-index: 2;
    background: var(--surface, #fff);
    border-top: 1px solid var(--border, #e5eaf0);
}
@media (max-width: 720px) {
    .location-modal {
        width: calc(100vw - 20px);
        max-height: calc(100dvh - 20px);
        border-radius: 16px;
    }
}
:global(.madina-settings-toast) {
    width: min(420px, calc(100vw - 28px)) !important;
    padding: 14px 16px !important;
    border: 1px solid #dce9e3 !important;
    border-radius: 14px !important;
    box-shadow: 0 18px 48px rgba(15, 23, 42, .16) !important;
    font-family: inherit !important;
}
:global(.madina-settings-toast .swal2-title) { color: #172b25 !important; font-size: 13px !important; font-weight: 650 !important; }
:global(.dark .madina-settings-toast) { background: #17231f !important; border-color: #344a40 !important; }
:global(.dark .madina-settings-toast .swal2-title) { color: #e5f2eb !important; }


/* ==========================================================================
   LOCATION DIRECTORY — refreshed enterprise list experience
   ========================================================================== */
.locations-page .stat-grid {
    gap: 14px;
    margin-bottom: 18px;
}
.locations-page .stat-card {
    min-height: 86px;
    padding: 15px 16px;
    border-radius: 14px;
    box-shadow: 0 3px 12px rgba(15, 23, 42, .035);
    transition: border-color .18s ease, transform .18s ease, box-shadow .18s ease;
}
.locations-page .stat-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(in srgb, var(--primary) 24%, var(--border));
    box-shadow: 0 8px 22px rgba(15, 23, 42, .055);
}
.locations-page .stat-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;
}
.locations-page .stat-card span {
    font-size: 10px;
    font-weight: 600;
    letter-spacing: .01em;
}
.locations-page .stat-card strong {
    margin-top: 5px;
    font-size: 23px;
    letter-spacing: -.035em;
}
.locations-page .location-directory-card {
    border-radius: 16px;
    box-shadow: 0 5px 22px rgba(15, 23, 42, .035);
}
.locations-page .directory-heading {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 18px 20px;
    border-bottom: 1px solid var(--border);
    background: linear-gradient(110deg,
        color-mix(in srgb, var(--primary) 4%, var(--surface)),
        var(--surface) 58%);
}
.locations-page .directory-heading-copy {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}
.locations-page .directory-heading-icon {
    display: grid;
    place-items: center;
    width: 42px;
    height: 42px;
    flex: 0 0 auto;
    border: 1px solid color-mix(in srgb, var(--primary) 18%, var(--border));
    border-radius: 12px;
    background: color-mix(in srgb, var(--primary) 8%, var(--surface));
    color: var(--primary);
}
.locations-page .directory-heading h2 {
    margin: 0;
    color: var(--text-primary);
    font-size: 14px;
    font-weight: 750;
    letter-spacing: -.02em;
}
.locations-page .directory-heading p {
    margin: 4px 0 0;
    color: var(--text-tertiary);
    font-size: 10px;
    line-height: 1.5;
}
.locations-page .directory-count {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    flex: 0 0 auto;
    padding: 8px 11px;
    border: 1px solid color-mix(in srgb, var(--primary) 16%, var(--border));
    border-radius: 999px;
    background: color-mix(in srgb, var(--primary) 5%, var(--surface));
    color: var(--text-secondary);
    font-size: 10px;
    font-weight: 650;
}
.locations-page .directory-count-dot {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--success, #0f9f6e);
    box-shadow: 0 0 0 3px color-mix(in srgb, var(--success, #0f9f6e) 12%, transparent);
}
.locations-page .toolbar {
    align-items: center;
    padding: 15px 18px;
    gap: 12px;
    background: var(--surface);
}
.locations-page .search-box {
    width: min(360px, 100%);
    height: 42px;
    padding: 0 13px;
    border-radius: 11px;
    background: var(--surface-muted, var(--surface));
}
.locations-page .search-box input {
    font-size: 11px;
}
.locations-page .toolbar-actions {
    gap: 8px;
    flex-wrap: wrap;
}
.locations-page .filter-control {
    height: 42px;
    min-width: 132px;
    border-radius: 10px;
    font-size: 10px;
}
.locations-page .access-btn {
    min-height: 42px;
    padding-inline: 14px;
    border-radius: 10px;
    font-size: 10px;
}
.locations-page .table-meta {
    min-height: 48px;
    padding-inline: 19px;
    background: color-mix(in srgb, var(--surface-muted) 45%, var(--surface));
    font-size: 10px;
}
.locations-page .table-wrap {
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--text-tertiary) 32%, transparent) transparent;
}
.locations-page .locations-table {
    width: 100%;
    min-width: 0;
    table-layout: fixed;
    border-collapse: separate;
    border-spacing: 0;
}
.locations-page .locations-table th {
    padding: 13px 15px;
    background: color-mix(in srgb, var(--surface-muted) 62%, var(--surface));
    color: var(--text-tertiary);
    font-size: 9px;
    letter-spacing: .055em;
}
.locations-page .locations-table th:nth-child(1) { width: 25%; }
.locations-page .locations-table th:nth-child(2) { width: 13%; }
.locations-page .locations-table th:nth-child(3) { width: 23%; }
.locations-page .locations-table th:nth-child(4) { width: 19%; }
.locations-page .locations-table th:nth-child(5) { width: 10%; }
.locations-page .locations-table th:nth-child(6) { width: 10%; }
.locations-page .locations-table td {
    padding: 15px;
    font-size: 10px;
    overflow-wrap: anywhere;
}
.locations-page .location-data-row {
    transition: background-color .16s ease;
}
.locations-page .location-data-row:hover {
    background: color-mix(in srgb, var(--primary) 3.5%, var(--surface));
}
.locations-page .location-cell {
    gap: 11px;
}
.locations-page .location-avatar {
    width: 42px;
    height: 42px;
    border-radius: 12px;
}
.locations-page .location-name-row {
    flex-wrap: wrap;
    gap: 7px;
}
.locations-page .location-name-link {
    max-width: 100%;
    color: var(--text-primary);
    font-size: 11px;
    line-height: 1.4;
}
.locations-page .location-name-link:hover {
    color: var(--primary);
}
.locations-page .location-code {
    margin-top: 5px;
    font-size: 9px;
    letter-spacing: .025em;
}
.locations-page .primary-badge,
.locations-page .type-badge,
.locations-page .status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-height: 23px;
    padding: 4px 8px;
    border-radius: 7px;
    font-size: 9px;
    font-weight: 700;
    white-space: nowrap;
}
.locations-page .type-badge {
    border: 1px solid var(--border);
    background: var(--surface-muted, var(--surface));
    color: var(--text-secondary);
}
.locations-page .address-cell strong {
    max-width: none;
    color: var(--text-primary);
    font-size: 10px;
    line-height: 1.45;
    white-space: normal;
}
.locations-page .address-cell .address-detail {
    max-width: none;
    margin-top: 5px;
    color: var(--text-tertiary);
    font-size: 9px;
    line-height: 1.5;
    overflow-wrap: anywhere;
    white-space: normal;
}
.locations-page .contact-cell {
    gap: 7px;
}
.locations-page .contact-cell span {
    align-items: flex-start;
    color: var(--text-secondary);
    font-size: 9px;
    line-height: 1.45;
    overflow-wrap: anywhere;
}
.locations-page .contact-cell span :deep(svg) {
    flex: 0 0 auto;
    margin-top: 1px;
}
.locations-page .row-actions {
    gap: 6px;
}
.locations-page .icon-only-btn {
    width: 34px;
    height: 34px;
    border-radius: 9px;
}
.locations-page .pagination-bar {
    min-height: 60px;
    padding: 12px 18px;
    background: color-mix(in srgb, var(--surface-muted) 42%, var(--surface));
}
.locations-page .pagination-summary,
.locations-page .page-size-control,
.locations-page .page-indicator {
    font-size: 10px;
}
.locations-page .pagination-btn {
    width: 34px;
    height: 34px;
    border-radius: 9px;
}
.locations-page .empty-state {
    min-height: 280px;
}
.locations-page .loading-state {
    min-height: 260px;
}
@media (max-width: 1120px) {
    .locations-page .toolbar {
        align-items: stretch;
        flex-direction: column;
    }
    .locations-page .search-box {
        width: 100%;
        max-width: none;
    }
    .locations-page .toolbar-actions {
        width: 100%;
    }
    .locations-page .filter-control {
        flex: 1 1 145px;
    }
}
@media (max-width: 820px) {
    .locations-page .locations-table {
        min-width: 780px;
        table-layout: auto;
    }
    .locations-page .directory-heading {
        align-items: flex-start;
        flex-direction: column;
        padding: 16px;
    }
}
@media (max-width: 620px) {
    .locations-page .stat-grid {
        gap: 9px;
    }
    .locations-page .stat-card {
        min-height: 74px;
        padding: 11px;
        gap: 8px;
    }
    .locations-page .stat-icon {
        width: 35px;
        height: 35px;
    }
    .locations-page .stat-card strong {
        font-size: 20px;
    }
    .locations-page .toolbar-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .locations-page .filter-control,
    .locations-page .toolbar-actions .access-btn {
        width: 100%;
        min-width: 0;
    }
    .locations-page .table-meta {
        padding-inline: 13px;
    }
    .locations-page .pagination-bar {
        align-items: flex-start;
        flex-direction: column;
        padding: 13px;
    }
    .locations-page .pagination-controls {
        width: 100%;
        justify-content: flex-end;
    }
}
@media (prefers-reduced-motion: reduce) {
    .locations-page .stat-card,
    .locations-page .location-data-row {
        transition: none;
    }
}


/* Location directory: responsive card/grid presentation */
.locations-page .location-card-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    padding: 18px;
    background: #f8fafc;
}
.locations-page .location-directory-card {
    min-width: 0;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid #e5eaf0;
    border-radius: 17px;
    background: #fff;
    box-shadow: 0 2px 8px rgba(15, 23, 42, .025);
    transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
}
.locations-page .location-directory-card:hover {
    border-color: rgba(5, 160, 111, .32);
    box-shadow: 0 12px 28px rgba(15, 23, 42, .075);
    transform: translateY(-2px);
}
.locations-page .location-directory-card.is-primary {
    border-color: rgba(5, 160, 111, .28);
    background: linear-gradient(180deg, #fbfffd 0%, #fff 34%);
}
.locations-page .location-directory-card.is-inactive {
    background: #fcfcfd;
}
.locations-page .location-card-top {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    padding: 17px 17px 15px;
    border-bottom: 1px solid #eef1f4;
}
.locations-page .location-card-identity {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}
.locations-page .location-card-identity .location-avatar {
    width: 45px;
    height: 45px;
    flex: 0 0 45px;
    border-radius: 13px;
}
.locations-page .location-card-identity .location-main {
    min-width: 0;
}
.locations-page .location-card-identity .location-name-row {
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
}
.locations-page .location-card-identity .location-name-link {
    max-width: 100%;
    overflow-wrap: anywhere;
    color: #172b25;
    font-size: 14px;
    font-weight: 750;
    line-height: 1.45;
    text-align: left;
}
.locations-page .location-card-identity .location-name-link:hover {
    color: #07976a;
}
.locations-page .location-card-code-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 7px;
    margin-top: 5px;
}
.locations-page .location-card-separator {
    color: #c2cbd3;
}
.locations-page .location-card-code-row .type-badge {
    padding: 3px 8px;
    font-size: 10px;
}
.locations-page .location-card-status {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 9px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 700;
}
.locations-page .status-indicator {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}
.locations-page .location-card-body {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(0, .9fr);
    gap: 18px;
    padding: 17px;
    flex: 1;
}
.locations-page .location-card-info-block {
    min-width: 0;
}
.locations-page .location-card-info-label {
    display: flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 9px;
    color: #84909b;
    font-size: 10px;
    font-weight: 750;
    letter-spacing: .055em;
    text-transform: uppercase;
}
.locations-page .location-card-info-label :deep(svg) {
    color: #0b9d70;
}
.locations-page .location-card-address {
    display: block;
    color: #334155;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.5;
    overflow-wrap: anywhere;
}
.locations-page .location-card-address-detail {
    margin: 5px 0 0;
    color: #7c8794;
    font-size: 11px;
    line-height: 1.55;
    overflow-wrap: anywhere;
}
.locations-page .contact-info-block {
    padding-left: 16px;
    border-left: 1px solid #edf0f3;
}
.locations-page .location-card-contact-list {
    display: flex;
    flex-direction: column;
    gap: 9px;
}
.locations-page .location-card-contact-item {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    min-width: 0;
    color: #536273;
    font-size: 11px;
    line-height: 1.45;
    overflow-wrap: anywhere;
}
.locations-page .location-card-contact-item :deep(svg) {
    flex: 0 0 auto;
    margin-top: 1px;
    color: #8492a0;
}
.locations-page .location-card-no-contact {
    color: #9aa4af;
    font-size: 11px;
}
.locations-page .location-card-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 17px;
    border-top: 1px solid #eef1f4;
    background: #fcfdfd;
}
.locations-page .location-card-updated {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    color: #98a1ab;
    font-size: 10px;
}
.locations-page .location-card-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 6px;
}
.locations-page .location-card-action {
    min-height: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 0 10px;
    border: 1px solid #e6ebef;
    border-radius: 9px;
    background: #fff;
    color: #647181;
    font-size: 10px;
    font-weight: 700;
    cursor: pointer;
    transition: background .18s ease, color .18s ease, border-color .18s ease;
}
.locations-page .location-card-action:hover:not(:disabled) {
    border-color: #b8e4d3;
    background: #effaf5;
    color: #07885f;
}
.locations-page .location-card-action.status-action.danger:hover:not(:disabled) {
    border-color: #fecaca;
    background: #fff1f2;
    color: #dc3545;
}
.locations-page .location-card-action:disabled {
    opacity: .55;
    cursor: wait;
}
.locations-page .mini-action-spinner {
    width: 12px;
    height: 12px;
    border: 2px solid currentColor;
    border-right-color: transparent;
    border-radius: 50%;
    animation: location-card-spin .7s linear infinite;
}
@keyframes location-card-spin {
    to { transform: rotate(360deg); }
}
@media (max-width: 1050px) {
    .locations-page .location-card-grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 620px) {
    .locations-page .location-card-grid {
        gap: 11px;
        padding: 11px;
    }
    .locations-page .location-card-top {
        padding: 13px;
    }
    .locations-page .location-card-body {
        grid-template-columns: 1fr;
        gap: 14px;
        padding: 13px;
    }
    .locations-page .contact-info-block {
        padding: 12px 0 0;
        border-top: 1px solid #edf0f3;
        border-left: 0;
    }
    .locations-page .location-card-footer {
        align-items: flex-start;
        flex-direction: column;
        padding: 11px 13px;
    }
    .locations-page .location-card-actions {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
    .locations-page .location-card-action {
        padding-inline: 6px;
    }
}
@media (prefers-reduced-motion: reduce) {
    .locations-page .location-directory-card,
    .locations-page .location-card-action {
        transition: none;
    }
    .locations-page .mini-action-spinner {
        animation-duration: 1.5s;
    }
}
</style>
