<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    customer: Object,
})

const form = reactive({
    code: props.customer.code,
    name: props.customer.name,
    address: props.customer.address || '',
    npwp: props.customer.npwp || '',
    phone: props.customer.phone || '',
    email: props.customer.email || '',
    is_active: props.customer.is_active,
    contacts: props.customer.contacts || [{ name: '', role: '', phone: '', email: '' }],
})

const errors = ref({})
const isSubmitting = ref(false)

const addContact = () => {
    form.contacts.push({ name: '', role: '', phone: '', email: '' })
}

const removeContact = (index) => {
    if (form.contacts.length > 1) form.contacts.splice(index, 1)
}

const submit = () => {
    isSubmitting.value = true
    router.put(route('customers.update', props.customer), form, {
        onError: (err) => { errors.value = err; isSubmitting.value = false },
        onFinish: () => { isSubmitting.value = false },
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Edit Customer: {{ props.customer.name }}</h2>
                <a :href="route('customers.index')" class="btn-secondary">Kembali</a>
            </div>
        </template>

        <div class="max-w-4xl mx-auto card p-6">
            <form @submit.prevent="submit" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kode Customer *</label>
                        <input type="text" v-model="form.code" placeholder="CST-001"
                               class="input-field w-full" :class="{ 'border-red-500': errors.code }" />
                        <span v-if="errors.code" class="text-xs text-red-600 mt-1">{{ errors.code }}</span>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Nama Customer *</label>
                        <input type="text" v-model="form.name" placeholder="PT SAMUDERA JAYA"
                               class="input-field w-full" :class="{ 'border-red-500': errors.name }" />
                        <span v-if="errors.name" class="text-xs text-red-600 mt-1">{{ errors.name }}</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">NPWP</label>
                        <input type="text" v-model="form.npwp" placeholder="01.234.567.8-012.000"
                               class="input-field w-full" :class="{ 'border-red-500': errors.npwp }" />
                        <span v-if="errors.npwp" class="text-xs text-red-600 mt-1">{{ errors.npwp }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Telepon</label>
                        <input type="text" v-model="form.phone" placeholder="021-1234567"
                               class="input-field w-full" :class="{ 'border-red-500': errors.phone }" />
                        <span v-if="errors.phone" class="text-xs text-red-600 mt-1">{{ errors.phone }}</span>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" v-model="form.email" placeholder="procurement@samudera-jaya.com"
                           class="input-field w-full" :class="{ 'border-red-500': errors.email }" />
                    <span v-if="errors.email" class="text-xs text-red-600 mt-1">{{ errors.email }}</span>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                    <textarea v-model="form.address" rows="3" placeholder="Alamat lengkap..."
                              class="input-field w-full" :class="{ 'border-red-500': errors.address }"></textarea>
                    <span v-if="errors.address" class="text-xs text-red-600 mt-1">{{ errors.address }}</span>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Kontak Person (Dinamis)</label>
                    <div v-for="(contact, index) in form.contacts" :key="index" class="flex gap-2 items-center mb-2">
                        <input type="text" v-model="contact.name" placeholder="Nama" class="input-field flex-1" />
                        <input type="text" v-model="contact.role" placeholder="Jabatan" class="input-field flex-1" />
                        <input type="text" v-model="contact.phone" placeholder="Telepon" class="input-field flex-1" />
                        <input type="email" v-model="contact.email" placeholder="Email" class="input-field flex-1" />
                        <button v-if="form.contacts.length > 1" type="button" @click="removeContact(index)"
                                class="text-red-500 hover:text-red-700 p-2">✕</button>
                    </div>
                    <button type="button" @click="addContact" class="text-xs text-green-700 hover:text-green-900 font-medium">+ Tambah Kontak</button>
                </div>

                <div class="pt-2">
                    <label class="inline-flex items-center cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="rounded border-gray-300 text-green-700 shadow-sm focus:ring-green-600" />
                        <span class="ml-2 text-sm text-gray-700">Aktif</span>
                    </label>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4">
                    <a :href="route('customers.index')" class="btn-secondary">Batal</a>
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