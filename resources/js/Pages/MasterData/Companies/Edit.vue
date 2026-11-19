<script setup>
import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({
    company: Object,
})

const form = reactive({
    code: props.company.code,
    name: props.company.name,
    type: props.company.type,
    address: props.company.address || '',
    npwp: props.company.npwp || '',
    is_active: props.company.is_active,
    bank_accounts: props.company.bank_accounts || [{ bank_name: '', account_number: '', account_holder: '' }],
})

const errors = ref({})
const isSubmitting = ref(false)

const addBankAccount = () => {
    form.bank_accounts.push({ bank_name: '', account_number: '', account_holder: '' })
}

const removeBankAccount = (index) => {
    form.bank_accounts.splice(index, 1)
}

const submit = () => {
    isSubmitting.value = true
    router.put(route('companies.update', props.company), form, {
        onError: (err) => {
            errors.value = err
            isSubmitting.value = false
        },
        onFinish: () => {
            isSubmitting.value = false
        },
    })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Edit Perusahaan: {{ props.company.name }}</h2>
                <a :href="route('companies.index')" class="btn-secondary">Kembali</a>
            </div>
        </template>

        <div class="max-w-4xl mx-auto card p-6">
            <form @submit.prevent="submit" class="space-y-6">
                <!-- Master Info -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Kode Perusahaan *</label>
                        <input type="text" v-model="form.code" placeholder="SIM, TIP, dll."
                               class="input-field w-full" :class="{ 'border-red-500': errors.code }" />
                        <span v-if="errors.code" class="text-xs text-red-600 mt-1">{{ errors.code }}</span>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tipe *</label>
                        <select v-model="form.type" class="input-field w-full" :class="{ 'border-red-500': errors.type }">
                            <option value="PT">PT (Perseroan Terbatas)</option>
                            <option value="CV">CV (Commanditaire Vennootschap)</option>
                        </select>
                        <span v-if="errors.type" class="text-xs text-red-600 mt-1">{{ errors.type }}</span>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                        <div class="pt-2">
                            <label class="inline-flex items-center cursor-pointer">
                                <input type="checkbox" v-model="form.is_active" class="rounded border-gray-300 text-green-700 shadow-sm focus:ring-green-600" />
                                <span class="ml-2 text-sm text-gray-700">Aktif</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Nama Lengkap Perusahaan *</label>
                    <input type="text" v-model="form.name" placeholder="PT SAMUDERA INOVASI MANDIRI"
                           class="input-field w-full" :class="{ 'border-red-500': errors.name }" />
                    <span v-if="errors.name" class="text-xs text-red-600 mt-1">{{ errors.name }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">NPWP</label>
                        <input type="text" v-model="form.npwp" placeholder="01.234.567.8-012.000"
                               class="input-field w-full" :class="{ 'border-red-500': errors.npwp }" />
                        <span v-if="errors.npwp" class="text-xs text-red-600 mt-1">{{ errors.npwp }}</span>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Alamat</label>
                        <textarea v-model="form.address" rows="3" placeholder="Alamat kantor..."
                                  class="input-field w-full" :class="{ 'border-red-500': errors.address }"></textarea>
                        <span v-if="errors.address" class="text-xs text-red-600 mt-1">{{ errors.address }}</span>
                    </div>
                </div>

                <!-- Bank Accounts Dynamic Field -->
                <div class="border-t border-gray-200 pt-4">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-sm font-medium text-gray-800">Rekening Bank Perusahaan</h3>
                        <button type="button" @click="addBankAccount" class="text-xs text-green-700 hover:text-green-900 font-medium">
                            + Tambah Rekening
                        </button>
                    </div>

                    <div v-for="(bank, index) in form.bank_accounts" :key="index" class="flex gap-2 items-center mb-2">
                        <input type="text" v-model="bank.bank_name" placeholder="Nama Bank (BCA, Mandiri)" class="input-field flex-1" />
                        <input type="text" v-model="bank.account_number" placeholder="Nomor Rekening" class="input-field flex-1" />
                        <input type="text" v-model="bank.account_holder" placeholder="Atas Nama" class="input-field flex-1" />
                        <button v-if="form.bank_accounts.length > 1" type="button" @click="removeBankAccount(index)"
                                class="text-red-500 hover:text-red-700 p-2">✕</button>
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 pt-4">
                    <a :href="route('companies.index')" class="btn-secondary">Batal</a>
                    <button type="submit" :disabled="isSubmitting" class="btn-primary">
                        {{ isSubmitting ? 'Menyimpan...' : 'Simpan Perubahan' }}
                    </button>
                </div>
            </form>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.input-field {
    @apply border-gray-300 rounded-md shadow-sm focus:border-green-600 focus:ring-green-600 px-3 py-2 text-sm;
}
.btn-primary {
    @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors disabled:opacity-50;
}
.btn-secondary {
    @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors;
}
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
</style>