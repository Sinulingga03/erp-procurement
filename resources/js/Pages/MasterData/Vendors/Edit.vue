<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    vendor: Object,
})

const form = reactive({
    code: props.vendor.code,
    name: props.vendor.name,
    address: props.vendor.address || '',
    npwp: props.vendor.npwp || '',
    phone: props.vendor.phone || '',
    email: props.vendor.email || '',
    default_top_days: props.vendor.default_top_days || 30,
    is_active: props.vendor.is_active,
    contacts: props.vendor.contacts || [{ name: '', role: '', phone: '', email: '' }],
    bank_accounts: props.vendor.bank_accounts || [{ bank_name: '', account_number: '', account_holder: '' }],
})

const errors = ref({})
const isSubmitting = ref(false)

const addContact = () => form.contacts.push({ name: '', role: '', phone: '', email: '' })
const removeContact = (i) => form.contacts.length > 1 && form.contacts.splice(i, 1)
const addBank = () => form.bank_accounts.push({ bank_name: '', account_number: '', account_holder: '' })
const removeBank = (i) => form.bank_accounts.length > 1 && form.bank_accounts.splice(i, 1)

const submit = () => {
    isSubmitting.value = true
    router.put(route('vendors.update', props.vendor), form, {
        onError: (err) => { errors.value = err; isSubmitting.value = false },
        onFinish: () => { isSubmitting.value = false },
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Edit Vendor: {{ props.vendor.name }}</h2>
                <a :href="route('vendors.index')" class="btn-secondary">Kembali</a>
            </div>
        </template>

        <div class="max-w-4xl mx-auto card p-6">
            <form @submit.prevent="submit" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kode Vendor *</label>
                        <input type="text" v-model="form.code" placeholder="VND-001"
                               class="input-field w-full" :class="{ 'border-red-500': errors.code }" />
                        <span v-if="errors.code" class="text-xs text-red-600 mt-1">{{ errors.code }}</span>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Vendor *</label>
                        <input type="text" v-model="form.name" placeholder="CV MITRA BAHARI"
                               class="input-field w-full" :class="{ 'border-red-500': errors.name }" />
                        <span v-if="errors.name" class="text-xs text-red-600 mt-1">{{ errors.name }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">NPWP</label>
                        <input type="text" v-model="form.npwp" placeholder="01.234.567.8-012.000"
                               class="input-field w-full" :class="{ 'border-red-500': errors.npwp }" />
                        <span v-if="errors.npwp" class="text-xs text-red-600 mt-1">{{ errors.npwp }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Telepon</label>
                        <input type="text" v-model="form.phone" placeholder="021-1234567"
                               class="input-field w-full" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">TOP Default (Hari)</label>
                        <input type="number" v-model.number="form.default_top_days" min="0" max="365"
                               class="input-field w-full" :class="{ 'border-red-500': errors.default_top_days }" />
                        <span v-if="errors.default_top_days" class="text-xs text-red-600 mt-1">{{ errors.default_top_days }}</span>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" v-model="form.email" placeholder="info@mitrabahari.com"
                           class="input-field w-full" :class="{ 'border-red-500': errors.email }" />
                    <span v-if="errors.email" class="text-xs text-red-600 mt-1">{{ errors.email }}</span>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                    <textarea v-model="form.address" rows="3" placeholder="Alamat lengkap..."
                              class="input-field w-full"></textarea>
                </div>

                <div class="border-t border-gray-200 pt-4">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-sm font-medium text-gray-800">Kontak Person</h3>
                        <button type="button" @click="addContact" class="text-xs text-green-700 hover:text-green-900 font-medium">+ Tambah</button>
                    </div>
                    <div v-for="(contact, index) in form.contacts" :key="index" class="flex gap-2 items-center mb-2">
                        <input type="text" v-model="contact.name" placeholder="Nama" class="input-field flex-1" />
                        <input type="text" v-model="contact.role" placeholder="Jabatan" class="input-field flex-1" />
                        <input type="text" v-model="contact.phone" placeholder="Telepon" class="input-field flex-1" />
                        <input type="email" v-model="contact.email" placeholder="Email" class="input-field flex-1" />
                        <button v-if="form.contacts.length > 1" type="button" @click="removeContact(index)"
                                class="text-red-500 hover:text-red-700 p-2">✕</button>
                    </div>
                </div>

                <div class="border-t border-gray-200 pt-4">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-sm font-medium text-gray-800">Rekening Bank</h3>
                        <button type="button" @click="addBank" class="text-xs text-green-700 hover:text-green-900 font-medium">+ Tambah</button>
                    </div>
                    <div v-for="(bank, index) in form.bank_accounts" :key="index" class="flex gap-2 items-center mb-2">
                        <input type="text" v-model="bank.bank_name" placeholder="Nama Bank" class="input-field flex-1" />
                        <input type="text" v-model="bank.account_number" placeholder="Nomor Rekening" class="input-field flex-1" />
                        <input type="text" v-model="bank.account_holder" placeholder="Atas Nama" class="input-field flex-1" />
                        <button v-if="form.bank_accounts.length > 1" type="button" @click="removeBank(index)"
                                class="text-red-500 hover:text-red-700 p-2">✕</button>
                    </div>
                </div>

                <div class="pt-2">
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="rounded border-gray-300 text-green-700 shadow-sm focus:ring-green-600" />
                        <span class="ml-2 text-sm text-gray-700">Aktif</span>
                    </label>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4">
                    <a :href="route('vendors.index')" class="btn-secondary">Batal</a>
                    <button type="submit" :disabled="isSubmitting" class="btn-primary">
                        {{ isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
.input-field { @apply border-gray-300 rounded-md shadow-sm focus:border-green-600 focus:ring-green-600 px-3 py-2 text-sm; }
.btn-primary { @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors disabled:opacity-50; }
.btn-secondary { @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors; }
</style>