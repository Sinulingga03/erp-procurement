<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps({ item: Object })

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}
</script>

<template>
    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold text-gray-800">Detail Item: {{ item.name }}</h2>
                <div class="flex gap-2">
                    <a :href="route('items.edit', item)" class="btn-primary">Edit</a>
                    <a :href="route('items.index')" class="btn-secondary">Kembali</a>
                </div>
            </div>
        </template>

        <div class="max-w-4xl mx-auto space-y-6">
            <div class="card p-6">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Informasi Item</h3>
                <dl class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                    <div>
                        <dt class="text-gray-500">Kode Item</dt>
                        <dd class="font-mono font-medium text-green-800 text-lg">{{ item.code }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Tipe</dt>
                        <dd class="font-medium capitalize">
                            <span class="inline-flex px-2 py-1 text-xs font-medium rounded-full bg-green-100 text-green-800">
                                {{ item.type }}
                            </span>
                        </dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Status</dt>
                        <dd class="font-medium">
                            <span :class="item.is_active ? 'badge-active' : 'badge-inactive'"
                                  class="inline-flex px-2 py-1 text-xs font-medium rounded-full">
                                {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </dd>
                    </div>
                    <div class="md:col-span-2">
                        <dt class="text-gray-500">Nama Item</dt>
                        <dd class="font-medium text-gray-900">{{ item.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Satuan</dt>
                        <dd class="font-mono text-green-800">{{ item.unit?.code }} - {{ item.unit?.name }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-500">Harga Standar</dt>
                        <dd class="font-mono text-green-800">{{ item.standard_price ? 'Rp ' + Number(item.standard_price).toLocaleString('id-ID') : '-' }}</dd>
                    </div>
                    <div class="md:col-span-3">
                        <dt class="text-gray-500">Deskripsi</dt>
                        <dd class="text-gray-600">{{ item.description || '-' }}</dd>
                    </div>
                </dl>
            </div>

            <div class="card p-6 bg-gray-50">
                <h3 class="text-lg font-semibold text-gray-800 mb-4 border-b pb-2">Metadata</h3>
                <dl class="grid grid-cols-2 gap-4 text-sm text-gray-600">
                    <div><dt class="text-gray-500">Dibuat</dt><dd>{{ formatDate(item.created_at) }}</dd></div>
                    <div><dt class="text-gray-500">Diupdate</dt><dd>{{ formatDate(item.updated_at) }}</dd></div>
                    <div v-if="item.deleted_at"><dt class="text-gray-500">Dihapus</dt><dd class="text-red-600">{{ formatDate(item.deleted_at) }}</dd></div>
                </dl>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

<style scoped>
.card { @apply bg-white rounded-lg shadow-sm border border-gray-100; }
.btn-primary { @apply inline-flex items-center px-4 py-2 bg-green-700 text-white text-sm font-medium rounded-md hover:bg-green-800 transition-colors; }
.btn-secondary { @apply inline-flex items-center px-4 py-2 border border-gray-300 text-gray-700 text-sm font-medium rounded-md hover:bg-gray-50 transition-colors; }
.badge-active { @apply bg-green-100 text-green-800; }
.badge-inactive { @apply bg-gray-100 text-gray-600; }
</style>