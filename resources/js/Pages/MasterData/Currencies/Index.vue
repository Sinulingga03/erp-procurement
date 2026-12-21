<script setup>
import { ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import TextInput from '@/Components/TextInput.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import Modal from '@/Components/Modal.vue';

const props = defineProps({
    currencies: Object,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || '');
const showModal = ref(false);
const editingId = ref(null);

const form = useForm({
    code: '',
    name: '',
    symbol: '',
    sort_order: 100,
    is_active: true,
});

let searchTimer = null;
watch([search, statusFilter], () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        router.get(route('currencies.index'), {
            search: search.value || undefined,
            status: statusFilter.value || undefined,
        }, { preserveState: true, replace: true });
    }, 300);
});

const openCreate = () => {
    editingId.value = null;
    form.reset();
    form.code = '';
    form.name = '';
    form.symbol = '';
    form.sort_order = 100;
    form.is_active = true;
    form.clearErrors();
    showModal.value = true;
};

const openEdit = (row) => {
    editingId.value = row.id;
    form.code = row.code;
    form.name = row.name;
    form.symbol = row.symbol || '';
    form.sort_order = row.sort_order ?? 100;
    form.is_active = Boolean(row.is_active);
    form.clearErrors();
    showModal.value = true;
};

const submit = () => {
    const payload = { ...form.data(), code: String(form.code || '').trim().toUpperCase() };
    if (editingId.value) {
        form.transform(() => payload).patch(route('currencies.update', editingId.value), {
            onSuccess: () => { showModal.value = false; },
        });
    } else {
        form.transform(() => payload).post(route('currencies.store'), {
            onSuccess: () => { showModal.value = false; },
        });
    }
};

const removeRow = (row) => {
    if (!confirm(`Hapus mata uang ${row.code}?`)) return;
    router.delete(route('currencies.destroy', row.id));
};
</script>

<template>
    <Head title="Master Mata Uang" />
    <AuthenticatedLayout>
        <div class="p-6 max-w-6xl mx-auto space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold text-[#1f1e1d]">Master Mata Uang</h1>
                    <p class="text-sm text-[#6b6a65]">Kelola mata uang untuk input harga vendor (transaksi barang/keperluan kapal).</p>
                </div>
                <PrimaryButton @click="openCreate">+ Tambah Mata Uang</PrimaryButton>
            </div>

            <div class="flex flex-wrap gap-3 bg-white p-4 rounded-xl border border-[#e5e4df]">
                <TextInput v-model="search" placeholder="Cari kode atau nama mata uang..." class="w-full sm:w-72" />
                <select v-model="statusFilter" class="rounded-lg border-[#e5e4df] text-sm focus:border-[#0F5C4D] focus:ring-[#0F5C4D]">
                    <option value="">Semua Status</option>
                    <option value="active">Aktif</option>
                    <option value="inactive">Nonaktif</option>
                </select>
            </div>

            <div class="bg-white rounded-xl border border-[#e5e4df] overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-[#faf9f5] text-[#4a4a46] border-b border-[#e5e4df]">
                        <tr>
                            <th class="text-left px-4 py-3 font-medium">Kode</th>
                            <th class="text-left px-4 py-3 font-medium">Simbol</th>
                            <th class="text-left px-4 py-3 font-medium">Nama Mata Uang</th>
                            <th class="text-left px-4 py-3 font-medium">Urutan</th>
                            <th class="text-left px-4 py-3 font-medium">Status</th>
                            <th class="text-right px-4 py-3 font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e5e4df]">
                        <tr v-for="c in currencies.data" :key="c.id" class="hover:bg-[#faf9f5]">
                            <td class="px-4 py-3 font-mono font-semibold text-[#1f1e1d]">{{ c.code }}</td>
                            <td class="px-4 py-3 font-mono text-[#4a4a46]">{{ c.symbol || '-' }}</td>
                            <td class="px-4 py-3 text-[#1f1e1d]">{{ c.name }}</td>
                            <td class="px-4 py-3 text-[#6b6a65]">{{ c.sort_order }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium"
                                    :class="c.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'"
                                >
                                    {{ c.is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <button type="button" class="text-xs font-medium text-[#0F5C4D] hover:underline" @click="openEdit(c)">Edit</button>
                                <button type="button" class="text-xs font-medium text-red-600 hover:underline" @click="removeRow(c)">Hapus</button>
                            </td>
                        </tr>
                        <tr v-if="!currencies.data?.length">
                            <td colspan="6" class="px-4 py-8 text-center text-[#6b6a65]">Belum ada data mata uang.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Modal :show="showModal" max-width="md" @close="showModal = false">
            <form @submit.prevent="submit" class="p-6 space-y-4">
                <h2 class="text-lg font-semibold text-[#1f1e1d]">
                    {{ editingId ? 'Edit Mata Uang' : 'Tambah Mata Uang' }}
                </h2>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <InputLabel value="Kode (ISO) *" />
                        <TextInput v-model="form.code" maxlength="10" placeholder="USD" class="mt-1 w-full uppercase font-mono" />
                        <InputError :message="form.errors.code" class="mt-1" />
                    </div>
                    <div>
                        <InputLabel value="Simbol" />
                        <TextInput v-model="form.symbol" maxlength="10" placeholder="$" class="mt-1 w-full font-mono" />
                        <InputError :message="form.errors.symbol" class="mt-1" />
                    </div>
                </div>
                <div>
                    <InputLabel value="Nama Mata Uang *" />
                    <TextInput v-model="form.name" maxlength="100" placeholder="Dolar Amerika Serikat" class="mt-1 w-full" />
                    <InputError :message="form.errors.name" class="mt-1" />
                </div>
                <div class="grid grid-cols-2 gap-3 items-center">
                    <div>
                        <InputLabel value="Urutan Tampil" />
                        <TextInput v-model.number="form.sort_order" type="number" min="0" class="mt-1 w-full" />
                        <InputError :message="form.errors.sort_order" class="mt-1" />
                    </div>
                    <label class="inline-flex items-center gap-2 mt-5 cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="rounded border-[#e5e4df] text-[#0F5C4D] focus:ring-[#0F5C4D]" />
                        <span class="text-sm text-[#1f1e1d]">Aktif digunakan</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <SecondaryButton type="button" @click="showModal = false">Batal</SecondaryButton>
                    <PrimaryButton :disabled="form.processing">Simpan</PrimaryButton>
                </div>
            </form>
        </Modal>
    </AuthenticatedLayout>
</template>
