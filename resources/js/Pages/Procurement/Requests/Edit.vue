<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import SelectInput from '@/Components/SelectInput.vue';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

const props = defineProps({
    request: { type: Object, required: true },
    customers: { type: Array, default: () => [] },
    vessels: { type: Array, default: () => [] },
    items: { type: Array, default: () => [] },
    vendors: { type: Array, default: () => [] },
    pics: { type: Array, default: () => [] },
});

const form = useForm({
    version: props.request.version ?? 0,
    request_date: props.request.request_date ? String(props.request.request_date).substring(0, 10) : '',
    customer_id: props.request.customer_id ?? '',
    vessel_id: props.request.vessel_id ?? '',
    pic_id: props.request.pic_id ?? '',
    notes: props.request.notes ?? '',
    items: props.request.items?.length
            ? props.request.items.map(it => {
                const opt = it.price_options?.[0];
                return {
                    id: it.id,
                    item_id: it.item_id,
                    quantity: it.quantity,
                    unit_price: opt?.cost_price ?? 0,
                    vendor_id: opt?.vendor_id ?? null,
                    notes: it.notes ?? '',
                };
            })
            : [{ item_id: '', quantity: 1, unit_price: 0, vendor_id: null, notes: '' }],
});

const customerOptions = computed(() => props.customers.map(c => ({ value: c.id, label: `${c.code} - ${c.name}` })));
const filteredVessels = computed(() => {
    if (!form.customer_id) {
        return props.vessels;
    }
    const list = props.vessels.filter(v => Number(v.customer_id) === Number(form.customer_id));
    // pastikan kapal yang sedang dipakai tetap muncul walau beda owner
    if (form.vessel_id && !list.some(v => Number(v.id) === Number(form.vessel_id))) {
        const current = props.vessels.find(v => Number(v.id) === Number(form.vessel_id));
        if (current) {
            return [...list, current];
        }
    }
    return list;
});
const vesselOptions = computed(() => filteredVessels.value.map(v => ({ value: v.id, label: `${v.code} - ${v.name}` })));
const picOptions = computed(() => props.pics.map(p => ({ value: p.id, label: p.name })));
const itemOptions = computed(() => props.items.map(i => ({ value: i.id, label: `${i.code} - ${i.name}` })));
const vendorOptions = computed(() => props.vendors.map(v => ({ value: v.id, label: v.name })));

watch(() => form.customer_id, (newCustId, oldCustId) => {
    if (!newCustId || newCustId === oldCustId) {
        return;
    }
    const matching = props.vessels.filter(v => Number(v.customer_id) === Number(newCustId));
    if (matching.length === 1) {
        form.vessel_id = matching[0].id;
    } else if (!matching.some(v => Number(v.id) === Number(form.vessel_id))) {
        form.vessel_id = '';
    }
});

const addItem = () => form.items.push({ item_id: '', quantity: 1, unit_price: 0, vendor_id: null, notes: '' });
const removeItem = (idx) => { if (form.items.length > 1) form.items.splice(idx, 1); };

const submit = () => form.put(route('requests.update', props.request.id));
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-xl font-semibold text-[#1f1e1d]">Edit Request</h2>
                    <p class="text-xs text-[#6b6a68]">{{ request.request_number }}</p>
                </div>
                <a :href="route('requests.index')" class="px-3 py-1.5 text-sm rounded-lg border border-[#e5e4df] text-[#6b6a68] hover:bg-white transition">Kembali</a>
            </div>
        </template>

        <form @submit.prevent="submit" class="max-w-5xl mx-auto space-y-6">
            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <h3 class="text-base font-semibold text-[#1f1e1d]">Informasi Utama</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Tanggal Request *</label>
                        <input type="date" v-model="form.request_date" required class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">PIC</label>
                        <SelectInput v-model="form.pic_id" :options="picOptions" placeholder="Pilih PIC" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Pelanggan *</label>
                        <SelectInput v-model="form.customer_id" :options="customerOptions" placeholder="Pilih Pelanggan" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#6b6a68] mb-1">Kapal *</label>
                        <SelectInput v-model="form.vessel_id" :options="vesselOptions" placeholder="Pilih Kapal" />
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-[#6b6a68] mb-1">Catatan</label>
                    <textarea v-model="form.notes" rows="2" class="w-full px-3 py-2 border border-[#e5e4df] rounded-lg text-sm focus:ring-2 focus:ring-[#0F5C4D]"></textarea>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e5e4df] p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-semibold text-[#1f1e1d]">Daftar Item</h3>
                    <button type="button" @click="addItem" class="px-3 py-1.5 text-xs font-medium text-[#0F5C4D] bg-[#ecf7f5] rounded-lg hover:bg-[#d8f0ec] transition">+ Tambah Baris</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-[#e5e4df] bg-[#faf9f5]">
                                <th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Item</th>
                                <th class="px-3 py-2 text-left font-medium text-[#6b6a68] w-52">Vendor</th>
                                <th class="px-3 py-2 text-right font-medium text-[#6b6a68] w-28">Qty</th>
                                <th class="px-3 py-2 text-right font-medium text-[#6b6a68] w-36">Harga Satuan</th>
                                <th class="px-3 py-2 text-left font-medium text-[#6b6a68]">Catatan</th>
                                <th class="px-3 py-2 text-center w-12"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e5e4df]">
                            <tr v-for="(it, idx) in form.items" :key="idx">
                                <td class="px-3 py-2">
                                    <SelectInput v-model="it.item_id" :options="itemOptions" placeholder="Pilih Item" />
                                </td>
                                <td class="px-3 py-2">
                                    <SelectInput v-model="it.vendor_id" :options="vendorOptions" placeholder="Pilih Vendor" />
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" v-model.number="it.quantity" min="1" step="any" class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-right text-sm" />
                                </td>
                                <td class="px-3 py-2">
                                    <input type="number" v-model.number="it.unit_price" min="0" step="any" class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-right text-sm" />
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" v-model="it.notes" class="w-full px-2 py-1.5 border border-[#e5e4df] rounded text-sm" />
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <button type="button" @click="removeItem(idx)" class="text-red-500 hover:text-red-700 font-bold">✕</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a :href="route('requests.index')" class="px-4 py-2 border border-[#e5e4df] rounded-lg text-sm text-[#6b6a68] hover:bg-white transition">Batal</a>
                <button type="submit" :disabled="form.processing" class="px-5 py-2 bg-[#0F5C4D] text-white rounded-lg text-sm font-medium hover:bg-[#0d4d41] transition disabled:opacity-50">
                    {{ form.processing ? 'Menyimpan...' : 'Perbarui Request' }}
                </button>
            </div>
        </form>
    </AuthenticatedLayout>
</template>