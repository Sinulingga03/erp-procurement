<script setup>
import { computed, ref, watch } from 'vue';
import { Head, usePage, router, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import SelectInput from '@/Components/SelectInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Dropdown from '@/Components/Dropdown.vue';
import DropdownLink from '@/Components/DropdownLink.vue';
import Modal from '@/Components/Modal.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Pagination from '@/Components/Pagination.vue';

defineProps({
    items: Object,
    filters: Object,
    vendors: Array,
});

const page = usePage();

const search = ref(page.props.filters?.search || '');
const statusFilter = ref(page.props.filters?.status || '');
const vendorFilter = ref(page.props.filters?.vendor_id || '');
const perPage = ref(page.props.filters?.per_page || 15);

const debounce = (fn, delay) => {
    let timer = null;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), delay);
    };
};

const statusLabels = {
    draft: 'Draft',
    submitted: 'Diajukan',
    scheduled_payment: 'Jadwal Bayar',
    paid: 'Lunas',
    cancelled: 'Dibatalkan',
};

const statusColors = {
    draft: 'bg-gray-100 text-gray-800',
    submitted: 'bg-blue-100 text-blue-800',
    scheduled_payment: 'bg-amber-100 text-amber-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-red-100 text-red-800',
};

const statusOptions = [
    { value: 'draft', label: 'Draft' },
    { value: 'submitted', label: 'Diajukan' },
    { value: 'scheduled_payment', label: 'Jadwal Bayar' },
    { value: 'paid', label: 'Lunas' },
    { value: 'cancelled', label: 'Dibatalkan' },
];

const vendorOptions = computed(() =>
    (page.props.vendors || []).map((v) => ({ value: v.id, label: `${v.code} - ${v.name}` })),
);

const perPageOptions = [
    { value: 10, label: '10' },
    { value: 15, label: '15' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
    { value: 100, label: '100' },
];

const applyFilters = () => {
    const params = {};
    if (search.value) params.search = search.value;
    if (statusFilter.value) params.status = statusFilter.value;
    if (vendorFilter.value) params.vendor_id = vendorFilter.value;
    if (perPage.value !== 15) params.per_page = perPage.value;

    router.get(route('tukar-fakturs.index'), params, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
};

const debouncedApplyFilters = debounce(applyFilters, 300);

watch(search, () => debouncedApplyFilters());
watch([statusFilter, vendorFilter, perPage], () => applyFilters());

watch(
    () => page.props.filters,
    (f) => {
        if (!f) return;
        search.value = f.search || '';
        statusFilter.value = f.status || '';
        vendorFilter.value = f.vendor_id || '';
        perPage.value = f.per_page || 15;
    },
    { deep: true },
);

const showDeleteModal = ref(false);
const deletingItem = ref(null);

const confirmDelete = (item) => {
    deletingItem.value = item;
    showDeleteModal.value = true;
};

const executeDelete = () => {
    if (!deletingItem.value) return;
    router.delete(route('tukar-fakturs.destroy', deletingItem.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            deletingItem.value = null;
        },
    });
};

const resetFilters = () => {
    search.value = '';
    statusFilter.value = '';
    vendorFilter.value = '';
    perPage.value = 15;
    applyFilters();
};
</script>

<template>
    <Head title="Tukar Faktur" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Tukar Faktur</h2>
                    <p class="mt-0.5 text-sm text-[#6b6a68]">
                        Kelola tukar faktur vendor dengan TOP, jatuh tempo, dan pengingat.
                    </p>
                </div>
                <PrimaryButton @click="router.visit(route('tukar-fakturs.create'))">
                    Buat Tukar Faktur
                </PrimaryButton>
            </div>
        </template>

        <div class="py-6">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <!-- Filters -->
                <div class="mb-6 rounded-xl border border-[#e5e4df] bg-white p-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                        <div class="lg:col-span-2">
                            <InputLabel value="Cari" />
                            <TextInput
                                v-model="search"
                                class="mt-1 w-full"
                                placeholder="Nomor TF, PO Sillo, DO Sillo, catatan, vendor..."
                            />
                        </div>
                        <div>
                            <InputLabel value="Status" />
                            <SelectInput
                                v-model="statusFilter"
                                class="mt-1"
                                :options="statusOptions"
                                placeholder="Semua Status"
                            />
                        </div>
                        <div>
                            <InputLabel value="Vendor" />
                            <SelectInput
                                v-model="vendorFilter"
                                class="mt-1"
                                :options="vendorOptions"
                                placeholder="Semua Vendor"
                            />
                        </div>
                        <div>
                            <InputLabel value="Per Halaman" />
                            <SelectInput
                                v-model="perPage"
                                class="mt-1"
                                :options="perPageOptions"
                                placeholder="15"
                            />
                        </div>
                    </div>
                </div>

                <!-- Table -->
                <div class="overflow-hidden rounded-xl border border-[#e5e4df] bg-white">
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[960px] text-sm">
                            <thead class="border-b border-[#e5e4df] bg-[#faf9f5]">
                                <tr>
                                    <th class="w-12 px-4 py-3 text-left font-medium text-[#6b6a68]">#</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Nomor TF</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Tanggal</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Perusahaan</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Vendor</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">PO Sillo / DO Sillo</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">TOP / Jatuh Tempo</th>
                                    <th class="px-4 py-3 text-right font-medium text-[#6b6a68]">Total</th>
                                    <th class="px-4 py-3 text-left font-medium text-[#6b6a68]">Status</th>
                                    <th class="w-32 px-4 py-3 text-right font-medium text-[#6b6a68]">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#e5e4df]">
                                <tr
                                    v-for="(tf, index) in items.data"
                                    :key="tf.id"
                                    class="transition-colors hover:bg-[#faf9f5]"
                                >
                                    <td class="px-4 py-3 text-[#9e9d99]">
                                        {{ (items.current_page - 1) * items.per_page + index + 1 }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <Link
                                            :href="route('tukar-fakturs.show', tf.id)"
                                            class="font-mono font-medium text-[#0F5C4D] hover:underline"
                                        >
                                            {{ tf.tf_number }}
                                        </Link>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-[#6b6a68]">
                                        {{ tf.tf_date ? new Date(tf.tf_date).toLocaleDateString('id-ID') : '-' }}
                                    </td>
                                    <td class="px-4 py-3 text-[#1f1e1d]">
                                        {{ tf.company?.code }} - {{ tf.company?.name }}
                                    </td>
                                    <td class="px-4 py-3 text-[#6b6a68]">
                                        {{ tf.vendor?.code }} - {{ tf.vendor?.name }}
                                    </td>
                                    <td class="px-4 py-3 text-[#6b6a68]">
                                        <div v-if="tf.po_sillo" class="text-xs">
                                            <span class="font-medium text-[#0F5C4D]">PO Sillo:</span> {{ tf.po_sillo }}
                                        </div>
                                        <div v-if="tf.do_sillo" class="text-xs">
                                            <span class="font-medium text-[#0F5C4D]">DO Sillo:</span> {{ tf.do_sillo }}
                                        </div>
                                        <span v-if="!tf.po_sillo && !tf.do_sillo" class="text-xs text-[#c5c4be]">-</span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-[#6b6a68]">
                                        <div>TOP: {{ tf.top_days }} hari</div>
                                        <div>
                                            JT:
                                            {{ tf.due_date ? new Date(tf.due_date).toLocaleDateString('id-ID') : '-' }}
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-[#1f1e1d]">
                                        Rp {{ Number(tf.total_amount).toLocaleString('id-ID') }}
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <span
                                            class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium"
                                            :class="statusColors[tf.status] || 'bg-gray-100 text-gray-700'"
                                        >
                                            {{ statusLabels[tf.status] || tf.status }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right">
                                        <Dropdown align="right" width="52">
                                            <template #trigger>
                                                <button
                                                    type="button"
                                                    class="inline-flex items-center gap-1.5 rounded-lg border border-[#e5e4df] bg-white px-3 py-1.5 text-sm font-medium text-[#6b6a68] transition-colors hover:bg-[#f5f4ef] hover:text-[#1f1e1d]"
                                                >
                                                    Aksi
                                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path
                                                            stroke-linecap="round"
                                                            stroke-linejoin="round"
                                                            stroke-width="2"
                                                            d="M19 9l-7 7-7-7"
                                                        />
                                                    </svg>
                                                </button>
                                            </template>

                                            <template #content>
                                                <DropdownLink :href="route('tukar-fakturs.show', tf.id)">
                                                    Lihat Detail
                                                </DropdownLink>
                                                <DropdownLink :href="route('tukar-fakturs.edit', tf.id)">
                                                    Edit
                                                </DropdownLink>
                                                <DropdownLink
                                                    :href="route('print.tukar-faktur', tf.id)"
                                                    target="_blank"
                                                    rel="noopener"
                                                >
                                                    Cetak
                                                </DropdownLink>
                                                <button
                                                    type="button"
                                                    role="menuitem"
                                                    class="flex w-full items-center px-3 py-2 text-start text-[13px] leading-5 text-red-600 transition-colors hover:bg-red-50 focus:bg-red-50 focus:outline-none"
                                                    @click="confirmDelete(tf)"
                                                >
                                                    Hapus
                                                </button>
                                            </template>
                                        </Dropdown>
                                    </td>
                                </tr>

                                <tr v-if="items.data.length === 0">
                                    <td colspan="10" class="px-4 py-12 text-center">
                                        <svg
                                            class="mx-auto h-12 w-12 text-[#c5c4be]"
                                            fill="none"
                                            stroke="currentColor"
                                            viewBox="0 0 24 24"
                                        >
                                            <path
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                                stroke-width="2"
                                                d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"
                                            />
                                        </svg>
                                        <h3 class="mt-2 text-sm font-medium text-[#6b6a68]">Belum ada Tukar Faktur</h3>
                                        <p class="mt-1 text-sm text-[#9e9d99]">
                                            Mulai dengan membuat Tukar Faktur baru.
                                        </p>
                                        <div class="mt-4">
                                            <PrimaryButton @click="router.visit(route('tukar-fakturs.create'))">
                                                Buat Tukar Faktur
                                            </PrimaryButton>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="items.last_page > 1" class="border-t border-[#e5e4df] bg-[#faf9f5] px-4 py-3">
                        <Pagination :links="items.links" />
                    </div>
                </div>
            </div>
        </div>

        <Modal :show="showDeleteModal" max-width="md" @close="showDeleteModal = false">
            <div class="p-6">
                <h3 class="mb-2 text-lg font-semibold text-[#1f1e1d]">Hapus Tukar Faktur</h3>
                <p class="mb-6 text-sm text-[#6b6a68]">
                    Yakin ingin menghapus
                    <strong class="text-[#1f1e1d]">{{ deletingItem?.tf_number }}</strong>? Tindakan ini tidak
                    dapat dibatalkan.
                </p>
                <div class="flex justify-end gap-3">
                    <SecondaryButton @click="showDeleteModal = false">Batal</SecondaryButton>
                    <DangerButton @click="executeDelete">Hapus</DangerButton>
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>