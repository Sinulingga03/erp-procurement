<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    tukarFaktur: { type: Object, required: true },
    companies: { type: Array, default: () => [] },
    vendorInvoices: { type: Array, default: () => [] },
    vendors: { type: Array, default: () => [] }
});

const companiesOptions = computed(() => props.companies.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vendorsOptions = computed(() => props.vendors.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));
const vendorInvoicesOptions = computed(() => props.vendorInvoices.map(o => ({ value: o.id, label: o.code ? `${o.code} - ${o.name}` : (o.name || o.po_number || o.pr_number || o.invoice_number || o.do_number || o.quotation_number || o.id) })));

const form = useForm({
    company_id: props.tukarFaktur.company_id ?? '',
    vendor_id: props.tukarFaktur.vendor_id ?? '',
    vendor_invoice_id: props.tukarFaktur.vendor_invoice_id ?? '',
    tf_date: props.tukarFaktur.tf_date ? String(props.tukarFaktur.tf_date).substring(0, 10) : '',
    top_days: props.tukarFaktur.top_days ?? 0,
    due_date: props.tukarFaktur.due_date ? String(props.tukarFaktur.due_date).substring(0, 10) : '',
    total_amount: props.tukarFaktur.total_amount ?? 0,
    po_sillo: props.tukarFaktur.po_sillo ?? '',
    do_sillo: props.tukarFaktur.do_sillo ?? '',
    notes: props.tukarFaktur.notes ?? ''
});


const submit = () => form.put(route('tukar-fakturs.update', props.tukarFaktur.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Tukar Faktur</h2>
                    <p class="text-xs text-[#6b6a68]">{{ tukarFaktur.tf_number ?? '' }}</p>
                </div>
                <a :href="route('tukar-fakturs.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Perusahaan *</label>
                        <SelectInput v-model="form.company_id" :options="companiesOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.company_id" class="text-xs text-red-600">{{ form.errors.company_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Vendor *</label>
                        <SelectInput v-model="form.vendor_id" :options="vendorsOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_id" class="text-xs text-red-600">{{ form.errors.vendor_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Invoice Vendor</label>
                        <SelectInput v-model="form.vendor_invoice_id" :options="vendorInvoicesOptions" placeholder="Pilih..." />
                        <span v-if="form.errors.vendor_invoice_id" class="text-xs text-red-600">{{ form.errors.vendor_invoice_id }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal TF *</label>
                        <input type="date" v-model="form.tf_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.tf_date" class="text-xs text-red-600">{{ form.errors.tf_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">TOP (Hari) *</label>
                        <input type="number" v-model.number="form.top_days" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.top_days" class="text-xs text-red-600">{{ form.errors.top_days }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Jatuh Tempo *</label>
                        <input type="date" v-model="form.due_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.due_date" class="text-xs text-red-600">{{ form.errors.due_date }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Total Amount *</label>
                        <input type="number" v-model.number="form.total_amount" step="any" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.total_amount" class="text-xs text-red-600">{{ form.errors.total_amount }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PO Sillo</label>
                        <input type="text" v-model="form.po_sillo"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.po_sillo" class="text-xs text-red-600">{{ form.errors.po_sillo }}</span>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">DO Sillo</label>
                        <input type="text" v-model="form.do_sillo"  class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                        <span v-if="form.errors.do_sillo" class="text-xs text-red-600">{{ form.errors.do_sillo }}</span>
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Catatan</label>
                        <textarea v-model="form.notes" rows="3" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]"></textarea>
                        <span v-if="form.errors.notes" class="text-xs text-red-600">{{ form.errors.notes }}</span>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a :href="route('tukar-fakturs.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>