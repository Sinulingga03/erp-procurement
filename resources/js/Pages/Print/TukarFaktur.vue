<script setup>
import { computed } from 'vue'

defineProps({
    tukarFaktur: Object,
})

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    })
}

const formatCurrency = (amount) => {
    if (!amount) return 'Rp 0'
    return 'Rp ' + Number(amount).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const statusLabels = {
    draft: 'DRAFT',
    submitted: 'DIAJUKAN',
    approved: 'DISETUJUI',
    rejected: 'DITOLAK',
    paid: 'LUNAS',
}

const statusColors = {
    draft: 'border-gray-400 text-gray-600',
    submitted: 'border-blue-500 text-blue-700 bg-blue-50',
    approved: 'border-green-500 text-green-700 bg-green-50',
    rejected: 'border-red-500 text-red-700 bg-red-50',
    paid: 'border-purple-500 text-purple-700 bg-purple-50',
}

const printDate = new Date().toLocaleDateString('id-ID', {
    day: '2-digit',
    month: 'long',
    year: 'numeric',
})

// Trigger print on mount
onMounted(() => {
    window.print()
})
</script>

<template>
    <div class="print-only">
        <button @click="window.print()" class="no-print fixed top-4 right-4 bg-green-700 text-white px-4 py-2 rounded shadow-lg hover:bg-green-800 transition z-50">
            Cetak / Simpan PDF
        </button>
    </div>

    <div class="a4-sheet">
        <!-- Kop Surat -->
        <div class="kop-surat">
            <div class="flex items-start justify-between mb-4">
                <div v-if="tukarFaktur.company?.logo" class="w-20 h-20">
                    <img :src="tukarFaktur.company.logo" alt="Logo" class="w-full h-full object-contain" />
                </div>
                <div v-else class="w-20 h-20 flex items-center justify-center bg-gray-100 rounded">
                    <span class="text-2xl font-bold text-green-800">{{ tukarFaktur.company?.code?.charAt(0) || 'S' }}</span>
                </div>
                <div class="flex-1 text-center mx-4">
                    <h1 class="text-xl font-bold text-green-900 mb-1">
                        {{ tukarFaktur.company?.name || '-' }}
                    </h1>
                    <p class="text-sm text-gray-600">{{ tukarFaktur.company?.address || 'Plaza SUA Lt. 8, Jl. TB Simatupang No. 8, Jakarta Selatan' }}</p>
                    <p class="text-sm text-gray-600">
                        NPWP: {{ tukarFaktur.company?.npwp || '01.234.567.8-012.000' }}
                    </p>
                </div>
            </div>
            <hr class="border-t-2 border-green-800 mb-4" />
        </div>

        <!-- Document Title -->
        <div class="text-center mb-6">
            <h2 class="text-2xl font-bold text-green-900 uppercase tracking-wide">TUKAR FAKTUR</h2>
            <p class="text-lg text-gray-700 mt-1">Bukti Pertukaran Faktur / Invoice Vendor</p>
            <div class="mt-2 inline-flex items-center px-3 py-1 rounded"
                 :class="statusColors[tukarFaktur.status]">
                <span class="text-sm font-bold">{{ statusLabels[tukarFaktur.status] || tukarFaktur.status }}</span>
            </div>
        </div>

        <!-- Header Info -->
        <div class="grid grid-cols-2 gap-4 mb-6 text-sm">
            <div>
                <table class="w-full">
                    <tr>
                        <td class="font-medium text-gray-700 w-32">Nomor TF</td>
                        <td class="font-bold text-gray-900">{{ tukarFaktur.tf_number }}</td>
                    </tr>
                    <tr>
                        <td class="font-medium text-gray-700">Tanggal TF</td>
                        <td>{{ formatDate(tukarFaktur.tf_date) }}</td>
                    </tr>
                    <tr>
                        <td class="font-medium text-gray-700">Perusahaan</td>
                        <td>{{ tukarFaktur.company?.code }} - {{ tukarFaktur.company?.name }}</td>
                    </tr>
                </table>
            </div>
            <div>
                <table class="w-full">
                    <tr>
                        <td class="font-medium text-gray-700 w-32">Vendor</td>
                        <td>{{ tukarFaktur.vendor?.code }} - {{ tukarFaktur.vendor?.name }}</td>
                    </tr>
                    <tr>
                        <td class="font-medium text-gray-700">TOP</td>
                        <td>{{ tukarFaktur.top_days }} Hari</td>
                    </tr>
                    <tr>
                        <td class="font-medium text-gray-700">Jatuh Tempo</td>
                        <td class="font-bold">{{ formatDate(tukarFaktur.due_date) }}</td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- PO Sillo & DO Sillo References -->
        <div v-if="tukarFaktur.po_sillo || tukarFaktur.do_sillo" class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6">
            <h3 class="font-bold text-green-800 mb-2 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                </svg>
                Referensi Sistem Sillo (Tracking DO)
            </h3>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <div v-if="tukarFaktur.po_sillo">
                    <span class="font-medium text-gray-700">PO Sillo:</span>
                    <span class="font-bold text-green-700 ml-2">{{ tukarFaktur.po_sillo }}</span>
                </div>
                <div v-if="tukarFaktur.do_sillo">
                    <span class="font-medium text-gray-700">DO Sillo:</span>
                    <span class="font-bold text-blue-700 ml-2">{{ tukarFaktur.do_sillo }}</span>
                </div>
            </div>
        </div>

        <!-- Invoice Vendor Reference -->
        <div v-if="tukarFaktur.vendor_invoice" class="bg-gray-50 border border-gray-200 rounded-lg p-4 mb-6">
            <h3 class="font-bold text-gray-800 mb-2">Referensi Invoice Vendor</h3>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <div>
                    <span class="font-medium text-gray-700">No. Invoice:</span>
                    <span class="ml-2">{{ tukarFaktur.vendor_invoice.invoice_number }}</span>
                </div>
                <div>
                    <span class="font-medium text-gray-700">Tanggal Invoice:</span>
                    <span class="ml-2">{{ formatDate(tukarFaktur.vendor_invoice.invoice_date) }}</span>
                </div>
                <div>
                    <span class="font-medium text-gray-700">Tanggal Diterima:</span>
                    <span class="ml-2">{{ formatDate(tukarFaktur.vendor_invoice.received_date) }}</span>
                </div>
                <div>
                    <span class="font-medium text-gray-700">Jumlah:</span>
                    <span class="ml-2 font-bold">{{ formatCurrency(tukarFaktur.vendor_invoice.amount) }}</span>
                </div>
            </div>
        </div>

        <!-- Items Table - In Tukar Faktur, usually shows invoice items summary -->
        <div class="mb-6">
            <h3 class="font-bold text-gray-800 mb-2">Rincian Tagihan</h3>
            <div class="overflow-x-auto">
                <table class="w-full border-collapse border border-gray-300 text-sm">
                    <thead class="bg-green-700 text-white">
                        <tr>
                            <th class="border border-gray-300 px-3 py-2 text-center w-12">No</th>
                            <th class="border border-gray-300 px-3 py-2">Uraian / Deskripsi</th>
                            <th class="border border-gray-300 px-3 py-2 text-center w-24">Satuan</th>
                            <th class="border border-gray-300 px-3 py-2 text-right w-24">Qty</th>
                            <th class="border border-gray-300 px-3 py-2 text-right w-32">Harga Satuan</th>
                            <th class="border border-gray-300 px-3 py-2 text-right w-32">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="tukarFaktur.vendor_invoice">
                            <td class="border border-gray-300 px-3 py-2 text-center">1</td>
                            <td class="border border-gray-300 px-3 py-2">
                                {{ tukarFaktur.vendor_invoice.notes || 'Pembayaran Invoice Vendor: ' + tukarFaktur.vendor_invoice.invoice_number }}
                            </td>
                            <td class="border border-gray-300 px-3 py-2 text-center">LS</td>
                            <td class="border border-gray-300 px-3 py-2 text-right">1</td>
                            <td class="border border-gray-300 px-3 py-2 text-right">{{ formatCurrency(tukarFaktur.total_amount) }}</td>
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold">{{ formatCurrency(tukarFaktur.total_amount) }}</td>
                        </tr>
                        <tr v-else>
                            <td class="border border-gray-300 px-3 py-2 text-center" colspan="6">Tidak ada rincian item</td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-gray-50">
                        <tr>
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold" colspan="5">TOTAL</td>
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold text-green-800">{{ formatCurrency(tukarFaktur.total_amount) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Attachments -->
        <div v-if="tukarFaktur.documents && tukarFaktur.documents.length > 0" class="mb-6">
            <h3 class="font-bold text-gray-800 mb-2">Lampiran</h3>
            <ul class="space-y-1 text-sm">
                <li v-for="doc in tukarFaktur.documents" :key="doc.id" class="flex items-center justify-between p-2 bg-gray-50 rounded">
                    <span>{{ doc.document_name }} ({{ doc.document_type }})</span>
                    <span :class="doc.is_verified ? 'text-green-600' : 'text-yellow-600'">
                        {{ doc.is_verified ? '✓ Terverifikasi' : '⏳ Menunggu Verifikasi' }}
                    </span>
                </li>
            </ul>
        </div>

        <!-- Notes -->
        <div v-if="tukarFaktur.notes" class="mb-6 p-4 bg-gray-50 border border-gray-200 rounded-lg">
            <h3 class="font-bold text-gray-800 mb-2">Catatan</h3>
            <p class="text-sm text-gray-600 whitespace-pre-line">{{ tukarFaktur.notes }}</p>
        </div>

        <!-- Signature Block -->
        <div class="grid grid-cols-3 gap-8 mt-10">
            <div class="text-center">
                <div class="h-24"></div>
                <p class="text-sm text-gray-600 border-t border-gray-300 pt-2">Mengetahui,</p>
                <p class="text-sm font-medium text-gray-900 mt-4">Direktur / Manajer Keuangan</p>
                <p class="text-xs text-gray-500 mt-2">({{ tukarFaktur.company?.code }})</p>
            </div>
            <div class="text-center">
                <div class="h-24"></div>
                <p class="text-sm text-gray-600 border-t border-gray-300 pt-2">Dibuat Oleh,</p>
                <p class="text-sm font-medium text-gray-900 mt-4">PIC Procurement / Finance</p>
            </div>
            <div class="text-center">
                <div class="h-24"></div>
                <p class="text-sm text-gray-600 border-t border-gray-300 pt-2">Vendor / Penerima,</p>
                <p class="text-sm font-medium text-gray-900 mt-4">{{ tukarFaktur.vendor?.name }}</p>
            </div>
        </div>

        <!-- Footer -->
        <div class="mt-10 text-center text-xs text-gray-400 border-t border-gray-200 pt-4">
            <p>Dicetak pada: {{ printDate }} | ERP PROCUREMENT</p>
            <p>Halaman ini dicetak dari sistem, berlaku tanpa tanda tangan basah jika sudah divalidasi digital.</p>
        </div>
    </div>

    <style scoped>
    .a4-sheet {
        width: 210mm;
        min-height: 297mm;
        padding: 15mm 20mm;
        box-sizing: border-box;
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        background: white;
    }

    .no-print {
        display: block;
    }

    .print-only {
        display: none;
    }

    @media print {
        .no-print {
            display: none !important;
        }

        .print-only {
            display: block !important;
        }

        .a4-sheet {
            margin: 0;
            padding: 15mm 20mm;
            box-shadow: none;
            page-break-after: always;
        }

        @page {
            size: A4 portrait;
            margin: 0;
        }

        body {
            margin: 0;
            padding: 0;
            background: #f3f4f6;
        }
    }
    </style>
</template>