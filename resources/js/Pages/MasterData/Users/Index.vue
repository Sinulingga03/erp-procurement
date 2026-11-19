<script setup>
import { computed, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Pagination from '@/Components/Pagination.vue';
import SelectInput from '@/Components/SelectInput.vue';

const props = defineProps({
    users: Object,
    roles: Array,
    filters: Object,
    counts: Object,
});

const page = usePage();
const errors = computed(() => page.props.errors || {});

const roleLabels = {
    'super-admin': 'Super Admin',
    'it-admin': 'IT Admin',
    'admin-procurement': 'Admin Procurement',
    'manajemen-purchasing': 'Manajemen Purchasing',
    'finance-admin': 'Finance Admin',
    'finance': 'Finance',
    'pic-purchasing': 'PIC Purchasing',
    'logistik': 'Logistik',
};
const roleLabel = (role) => roleLabels[role] || role;
const roleOptions = computed(() => [{ value: '', label: 'Semua Role' }, ...props.roles.map(r => ({ value: r, label: roleLabel(r) }))]);
const statusOptions = [
    { value: '', label: 'Semua Status' },
    { value: 'verified', label: 'Terverifikasi' },
    { value: 'unverified', label: 'Belum Verifikasi' },
];
const perPageOptions = [
    { value: 10, label: '10' },
    { value: 15, label: '15' },
    { value: 25, label: '25' },
    { value: 50, label: '50' },
];

const applyFilters = () => {
    const f = { ...props.filters };
    Object.keys(f).forEach((k) => { if (f[k] === '' || f[k] === null || f[k] === undefined) delete f[k]; });
    router.get(route('users.index'), f, { preserveState: true, preserveScroll: true, replace: true });
};

/* ---------- form ---------- */
const showForm = ref(false);
const editing = ref(null);
const form = useForm({ name: '', email: '', password: '', password_confirmation: '', roles: [] });

const openCreate = () => {
    editing.value = null;
    form.reset();
    form.clearErrors();
    showForm.value = true;
};

const openEdit = (user) => {
    editing.value = user;
    form.clearErrors();
    form.name = user.name;
    form.email = user.email;
    form.password = '';
    form.password_confirmation = '';
    form.roles = [...(user.roles || [])];
    showForm.value = true;
};

const toggleRole = (role) => {
    form.roles = form.roles.includes(role) ? form.roles.filter(r => r !== role) : [...form.roles, role];
};

const submit = () => {
    const options = {
        preserveScroll: true,
        onSuccess: () => { showForm.value = false; editing.value = null; form.reset(); },
    };
    if (editing.value) {
        form.patch(route('users.update', editing.value.id), options);
    } else {
        form.post(route('users.store'), options);
    }
};

/* ---------- verify & delete ---------- */
const verifyUser = (user) => router.patch(route('users.verify', user.id), {}, { preserveScroll: true });

const deleteTarget = ref(null);
const showDelete = ref(false);
const confirmDelete = (user) => { deleteTarget.value = user; showDelete.value = true; };
const executeDelete = () => {
    if (!deleteTarget.value) return;
    router.delete(route('users.destroy', deleteTarget.value.id), {
        preserveScroll: true,
        onSuccess: () => { showDelete.value = false; deleteTarget.value = null; },
        onError: () => { showDelete.value = false; },
    });
};

const fmtDate = (iso) => iso ? new Date(iso).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-';
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-xl font-semibold text-gray-800">Kelola User</h2>
                    <p class="text-sm text-[#6b6a68]">
                        {{ counts?.total ?? 0 }} akun · {{ counts?.verified ?? 0 }} terverifikasi
                    </p>
                </div>
                <button class="btn-primary" @click="openCreate">+ Tambah User</button>
            </div>
        </template>

        <div class="card p-6">
            <div class="flex flex-col md:flex-row gap-4 mb-6">
                <div class="flex-1 max-w-md">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Cari</label>
                    <input v-model="filters.search" type="text" @keyup.enter="applyFilters" placeholder="Nama atau email..." class="input-field w-full" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
                    <SelectInput v-model="filters.role" :options="roleOptions" @update:modelValue="applyFilters" />
                </div>
                <div class="flex-1 max-w-xs">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                    <SelectInput v-model="filters.status" :options="statusOptions" @update:modelValue="applyFilters" />
                </div>
                <div class="w-32">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Per Halaman</label>
                    <SelectInput v-model="filters.per_page" :options="perPageOptions" @update:modelValue="applyFilters" />
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm min-w-[880px]">
                    <thead class="bg-[#faf9f5] border-y border-[#e5e4df]">
                        <tr>
                            <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wider text-[#6b6a68]">Nama</th>
                            <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wider text-[#6b6a68]">Email</th>
                            <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wider text-[#6b6a68]">Role</th>
                            <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wider text-[#6b6a68]">Email Terverifikasi</th>
                            <th class="px-3 py-3 text-left text-xs font-semibold uppercase tracking-wider text-[#6b6a68]">Dibuat</th>
                            <th class="px-3 py-3 text-right text-xs font-semibold uppercase tracking-wider text-[#6b6a68]">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#f0efea]">
                        <tr v-for="user in users.data" :key="user.id" class="hover:bg-[#faf9f5]">
                            <td class="px-3 py-3 font-medium text-[#1f1e1d]">
                                {{ user.name }}
                                <span v-if="user.is_self" class="ml-2 text-[10px] px-1.5 py-0.5 rounded bg-[#ecf7f5] text-[#0F5C4D]">Anda</span>
                            </td>
                            <td class="px-3 py-3 text-[#6b6a68]">{{ user.email }}</td>
                            <td class="px-3 py-3">
                                <span v-for="role in user.roles" :key="role" class="inline-flex mr-1 px-2 py-0.5 text-xs font-medium rounded-full bg-[#ecf7f5] text-[#0F5C4D]">
                                    {{ roleLabel(role) }}
                                </span>
                                <span v-if="!user.roles?.length" class="text-[#9a9995]">-</span>
                            </td>
                            <td class="px-3 py-3">
                                <span v-if="user.email_verified_at" class="inline-flex px-2 py-0.5 text-xs font-medium rounded-full bg-green-100 text-green-800">Terverifikasi</span>
                                <button v-else class="btn-sm btn-secondary" @click="verifyUser(user)">Verifikasi</button>
                            </td>
                            <td class="px-3 py-3 text-[#6b6a68]">{{ fmtDate(user.created_at) }}</td>
                            <td class="px-3 py-3 text-right whitespace-nowrap">
                                <button class="btn-sm btn-primary" @click="openEdit(user)">Edit</button>
                                <button v-if="!user.is_self" class="btn-sm btn-danger ml-1" @click="confirmDelete(user)">Hapus</button>
                            </td>
                        </tr>
                        <tr v-if="!users.data.length">
                            <td colspan="6" class="px-3 py-10 text-center text-[#6b6a68]">Belum ada user yang cocok dengan filter.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                <Pagination :links="users.links" />
            </div>
        </div>

        <!-- Modal form -->
        <div v-if="showForm" class="fixed inset-0 z-50 flex items-start justify-center bg-black/40 p-4 overflow-y-auto" @click.self="showForm = false">
            <div class="w-full max-w-lg bg-white rounded-xl border border-[#e5e4df] shadow-xl mt-16">
                <div class="flex items-center justify-between px-5 py-4 border-b border-[#e5e4df]">
                    <h3 class="text-lg font-semibold">{{ editing ? 'Edit User' : 'Tambah User' }}</h3>
                    <button class="text-[#6b6a68] hover:text-[#1f1e1d] text-xl leading-none" @click="showForm = false">×</button>
                </div>
                <form class="p-5 space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama *</label>
                        <input v-model="form.name" type="text" class="input-field w-full" placeholder="Nama lengkap" />
                        <p v-if="errors.name" class="mt-1 text-xs text-red-600">{{ errors.name }}</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Email *</label>
                        <input v-model="form.email" type="email" class="input-field w-full" placeholder="nama@perusahaan.co.id" />
                        <p v-if="errors.email" class="mt-1 text-xs text-red-600">{{ errors.email }}</p>
                    </div>
                    <div class="grid sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Password {{ editing ? '(kosongkan bila tidak diubah)' : '*' }}
                            </label>
                            <input v-model="form.password" type="password" class="input-field w-full" autocomplete="new-password" />
                            <p v-if="errors.password" class="mt-1 text-xs text-red-600">{{ errors.password }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Ulangi Password</label>
                            <input v-model="form.password_confirmation" type="password" class="input-field w-full" autocomplete="new-password" />
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-2">Role *</label>
                        <div class="grid sm:grid-cols-2 gap-2">
                            <label v-for="role in roles" :key="role" class="flex items-center gap-2 px-3 py-2 rounded-lg border border-[#e5e4df] cursor-pointer hover:bg-[#faf9f5]">
                                <input type="checkbox" :checked="form.roles.includes(role)" @change="toggleRole(role)" class="rounded border-gray-300 text-[#0F5C4D] focus:ring-[#0F5C4D]" />
                                <span class="text-sm">{{ roleLabel(role) }}</span>
                            </label>
                        </div>
                        <p v-if="errors.roles" class="mt-1 text-xs text-red-600">{{ errors.roles }}</p>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" class="btn-secondary" @click="showForm = false">Batal</button>
                        <button type="submit" class="btn-primary" :disabled="form.processing">
                            {{ form.processing ? 'Menyimpan...' : (editing ? 'Simpan Perubahan' : 'Buat User') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal hapus -->
        <div v-if="showDelete" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="showDelete = false">
            <div class="w-full max-w-md bg-white rounded-xl border border-[#e5e4df] shadow-xl p-5">
                <h3 class="text-lg font-semibold mb-2">Hapus User</h3>
                <p class="text-sm text-[#6b6a68]">
                    Hapus <span class="font-medium text-[#1f1e1d]">{{ deleteTarget?.name }}</span> ({{ deleteTarget?.email }})?
                    Tindakan ini tidak dapat dibatalkan.
                </p>
                <p v-if="errors.user" class="mt-2 text-xs text-red-600">{{ errors.user }}</p>
                <div class="flex justify-end gap-2 mt-5">
                    <button class="btn-secondary" @click="showDelete = false">Batal</button>
                    <button class="btn-danger" @click="executeDelete">Hapus</button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
