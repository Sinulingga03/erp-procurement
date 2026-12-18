<script setup>
import { computed, onMounted, ref } from 'vue'

const props = defineProps({
    // Company letterhead
    company: {
        type: Object,
        default: () => ({ code: '', name: '-', address: '', npwp: '', logo: null }),
    },
    // Document header
    title: { type: String, required: true },
    subtitle: { type: String, default: '' },
    docNumber: { type: String, required: true },
    docDate: { type: String, required: true },
    status: { type: String, default: 'draft' },
    // Left/right meta grids
    metaLeft: { type: Array, default: () => [] }, // [{ label, value, bold? }]
    metaRight: { type: Array, default: () => [] },
    // Items table
    items: { type: Array, default: () => [] }, // [{ no, description, unit, qty, costPrice, price, total, remark?, price_includes_tax? }]
    // Optional remark column; only rendered when label is provided (remarks with print_on_quotation = 1)
    remarkLabel: { type: String, default: '' },
    // Force every text in the sheet to pure black (no green/gray accents)
    monochrome: { type: Boolean, default: false },
    // Totals
    totals: { type: Object, default: () => ({ subtotal: 0, taxRate: 0, taxAmount: 0, total: 0 }) },
    // Extras
    notes: { type: String, default: '' },
    extraSection: { type: Object, default: () => ({ title: '', rows: [] }) },
    references: { type: Array, default: () => [] }, // [{ label, value }]
    // Signatures
    signatures: { type: Array, default: () => [' manajer/direktur', 'Dibuat Oleh', 'Penerima'] },
    signLabels: { type: Array, default: () => ['Mengetahui,', 'Dibuat Oleh,', 'Penerima,'] },
    // Footer
    footerNote: { type: String, default: 'Dicetak dari sistem ERP PROCUREMENT. Halaman ini berlaku tanpa tanda tangan basah jika sudah divalidasi digital.' },
})

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}

const formatCurrency = (amount) => {
    if (!amount) return 'Rp 0'
    return 'Rp ' + Number(amount).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const hasTaxIncludedItems = computed(() => items.value.some(item => item.price_includes_tax === true))

const statusLabels = {
    draft: 'DRAFT', submitted: 'DIAJUKAN', sent: 'DIKIRIM', received: 'DITERIMA',
    in_quotation: 'DALAM KUTIPAN', in_delivery: 'DALAM PENGIRIMAN', in_progress: 'DIPROSES',
    in_transit: 'DALAM PERJALAN', approved: 'DISETUJUI', accepted: 'DITERIMA',
    active: 'AKTIF', completed: 'SELESAI', delivered: 'TERKIRIM', paid: 'LUNAS',
    verified: 'TERVERIFIKASI', issued: 'TERBIT', confirmed: 'Dikonfirmasi',
    partial: 'SEBAGIAN', revision: 'REVISI', rejected: 'DITOLAK',
    cancelled: 'DIBATALKAN', failed: 'GAGAL', pending: 'PENDING',
    printed: 'DICETAK',
}
const statusColors = {
    draft: 'border-gray-400 text-gray-600 bg-gray-50',
    submitted: 'border-blue-500 text-blue-700 bg-blue-50',
    sent: 'border-blue-500 text-blue-700 bg-blue-50',
    received: 'border-blue-500 text-blue-700 bg-blue-50',
    in_quotation: 'border-purple-500 text-purple-700 bg-purple-50',
    in_delivery: 'border-blue-500 text-blue-700 bg-blue-50',
    in_progress: 'border-blue-500 text-blue-700 bg-blue-50',
    in_transit: 'border-blue-500 text-blue-700 bg-blue-50',
    approved: 'border-green-500 text-green-700 bg-green-50',
    accepted: 'border-green-500 text-green-700 bg-green-50',
    active: 'border-green-500 text-green-700 bg-green-50',
    completed: 'border-green-500 text-green-700 bg-green-50',
    delivered: 'border-green-500 text-green-700 bg-green-50',
    paid: 'border-purple-500 text-purple-700 bg-purple-50',
    verified: 'border-purple-500 text-purple-700 bg-purple-50',
    issued: 'border-indigo-500 text-indigo-700 bg-indigo-50',
    confirmed: 'border-green-500 text-green-700 bg-green-50',
    partial: 'border-yellow-500 text-yellow-700 bg-yellow-50',
    revision: 'border-yellow-500 text-yellow-700 bg-yellow-50',
    rejected: 'border-red-500 text-red-700 bg-red-50',
    cancelled: 'border-red-500 text-red-700 bg-red-50',
    failed: 'border-red-500 text-red-700 bg-red-50',
    pending: 'border-gray-400 text-gray-600 bg-gray-50',
    printed: 'border-indigo-500 text-indigo-700 bg-indigo-50',
}

const printDate = computed(() => new Date().toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }))

const triggerPrint = ref(false)
onMounted(() => {
    // Allow a brief render before opening print dialog
    setTimeout(() => window.print(), 200)
})
</script>

<template>
    <div class="print-only">
        <button @click="window.print()" class="no-print fixed top-4 right-4 bg-green-700 text-white px-4 py-2 rounded shadow-lg hover:bg-green-800 transition z-50">
            Cetak / Simpan PDF
        </button>
    </div>

    <div class="a4-sheet" :class="{ mono: monochrome }">
        <!-- Kop Surat (Letterhead) -->
        <div class="kop-surat">
            <div class="flex items-start justify-between mb-4">
                <div v-if="company?.logo" class="w-20 h-20 flex-shrink-0">
                    <img :src="company.logo" alt="Logo" class="w-full h-full object-contain" />
                </div>
                <div v-else class="w-20 h-20 flex-shrink-0 flex items-center justify-center bg-gray-100 rounded">
                    <span class="text-2xl font-bold text-green-800">{{ company?.code?.charAt(0) || 'S' }}</span>
                </div>
                <div class="flex-1 text-center mx-4">
                    <h1 class="text-xl font-bold text-green-900 mb-1">{{ company?.name || '-' }}</h1>
                    <p class="text-sm text-gray-600">{{ company?.address || 'Plaza SUA Lt. 8, Jl. TB Simatupang No. 8, Jakarta Selatan' }}</p>
                    <p class="text-sm text-gray-600">NPWP: {{ company?.npwp || '01.234.567.8-012.000' }}</p>
                </div>
            </div>
            <hr class="border-t-2 border-green-800 mb-4" />
        </div>

        <!-- Document Title -->
        <div class="text-center mb-6">
            <h2 class="text-2xl font-bold text-green-900 uppercase tracking-wide">{{ title }}</h2>
            <p v-if="subtitle" class="text-lg text-gray-700 mt-1">{{ subtitle }}</p>
            <div class="mt-2 inline-flex items-center px-3 py-1 rounded" :class="statusColors[status] || 'border-gray-400 text-gray-600 bg-gray-50'">
                <span class="text-sm font-bold">{{ statusLabels[status] || status.toUpperCase() }}</span>
            </div>
        </div>

        <!-- Document Number & Date -->
        <div class="flex justify-center gap-6 mb-4 text-sm">
            <div><span class="font-medium text-gray-700">Nomor: </span><span class="font-bold text-gray-900">{{ docNumber }}</span></div>
            <div><span class="font-medium text-gray-700">Tanggal: </span>{{ formatDate(docDate) }}</div>
        </div>

        <!-- Meta Grids (Left / Right) -->
        <div v-if="metaLeft.length || metaRight.length" class="grid grid-cols-2 gap-2 mb-1 text-sm print-meta-grid">
            <div>
                <table class="w-full">
                    <tr v-for="(m, i) in metaLeft" :key="i">
                        <td class="font-medium text-gray-700 w-32">{{ m.label }}</td>
                        <td :class="m.bold ? 'font-bold text-gray-900' : 'text-gray-900'">{{ m.value }}</td>
                    </tr>
                </table>
            </div>
            <div>
                <table class="w-full">
                    <tr v-for="(m, i) in metaRight" :key="i">
                        <td class="font-medium text-gray-700 w-32">{{ m.label }}</td>
                        <td :class="m.bold ? 'font-bold text-gray-900' : 'text-gray-900'">{{ m.value }}</td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Extra References (PO Sillo / DO Sillo etc.)
        <div v-if="references.length" class="bg-green-50 border border-green-200 rounded-lg p-4 mb-6">
            <h3 class="font-bold text-green-800 mb-2 flex items-center gap-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                </svg>
                Referensi Sistem
            </h3> -->
            <!-- <div class="grid grid-cols-2 gap-2 text-sm">
                <div v-for="r in references" :key="r.label">
                    <span class="font-medium text-gray-700">{{ r.label }}:</span>
                    <span class="font-bold text-green-700 ml-2">{{ r.value }}</span>
                </div>
            </div> 
        </div>-->

        <!-- Extra Section (e.g., Invoice Vendor Reference) -->
        <div v-if="extraSection.title" class="bg-gray-50 border border-gray-200 rounded-lg p-4 mb-6">
            <h3 class="font-bold text-gray-800 mb-2">{{ extraSection.title }}</h3>
            <div class="grid grid-cols-2 gap-2 text-sm">
                <div v-for="(r, i) in extraSection.rows" :key="i">
                    <span class="font-medium text-gray-700">{{ r.label }}:</span>
                    <span class="ml-2" :class="r.bold ? 'font-bold text-gray-900' : ''">{{ r.value }}</span>
                </div>
            </div>
        </div>

        <!-- Items Table -->
        <div v-if="items.length" class="mb-6">
            <div class="overflow-x-auto">
                <table class="w-full border-collapse border border-gray-300 text-sm" style="table-layout: fixed;">
                    <thead class="bg-green-700 text-white">
                        <tr>
                            <th class="border border-gray-300 px-3 py-2 text-center whitespace-nowrap" :style="{ width: remarkLabel ? '4%' : '5%' }">No</th>
                            <th class="border border-gray-300 px-3 py-2" :style="{ width: remarkLabel ? '23%' : '32%' }">Uraian / Deskripsi</th>
                            <th v-if="remarkLabel" class="border border-gray-300 px-3 py-2" style="width: 18%">{{ remarkLabel }}</th>
                            <th class="border border-gray-300 px-3 py-2 text-center whitespace-nowrap" :style="{ width: remarkLabel ? '8%' : '9%' }">Satuan</th>
                            <th class="border border-gray-300 px-3 py-2 text-right" :style="{ width: remarkLabel ? '7%' : '8%' }">Qty</th>
                            <th class="border border-gray-300 px-3 py-2 text-right" :style="{ width: remarkLabel ? '11%' : '12%' }">Harga Jual</th>
                            <th class="border border-gray-300 px-3 py-2 text-right" :style="{ width: remarkLabel ? '11%' : '12%' }">Harga Pokok</th>
                            <th class="border border-gray-300 px-3 py-2 text-right" :style="{ width: remarkLabel ? '13%' : '14%' }">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="item in items" :key="item.no">
                            <td class="border border-gray-300 px-3 py-2 text-center">{{ item.no }}</td>
                            <td class="border border-gray-300 px-3 py-2 break-words">{{ item.description }}</td>
                            <td v-if="remarkLabel" class="border border-gray-300 px-3 py-2 break-words">{{ item.remark || '-' }}</td>
                            <td class="border border-gray-300 px-3 py-2 text-center">{{ item.unit }}</td>
                            <td class="border border-gray-300 px-3 py-2 text-right">{{ item.qty }}</td>
                            <td class="border border-gray-300 px-3 py-2 text-right">{{ formatCurrency(item.price) }}</td>
                            <td class="border border-gray-300 px-3 py-2 text-right">{{ formatCurrency(item.costPrice) }}</td>
                            <td class="border border-gray-300 px-3 py-2 text-right font-medium">{{ formatCurrency(item.total) }}</td>
                        </tr>
                    </tbody>
                    <tfoot class="bg-gray-50">
                        <tr>
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold" :colspan="remarkLabel ? 7 : 6">Subtotal</td>
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold">{{ formatCurrency(totals.subtotal || totals.total) }}</td>
                        </tr>
                        <tr v-if="totals.taxRate && totals.taxAmount">
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold" :colspan="remarkLabel ? 7 : 6">PPN ({{ totals.taxRate }}%)</td>
                            <td class="border border-gray-300 px-3 py-2 text-right font-bold">{{ formatCurrency(totals.taxAmount) }}</td>
                        </tr>
                        <tr>
                            <td class="border border-r-0 bg-slate-100 font-bold text-right py-2 px-3" :colspan="remarkLabel ? 7 : 6">TOTAL {{ totals.taxAmount ? 'AKUMULASI TAGIHAN (RP)' : '' }}</td>
                            <td class="border border-l-0 bg-slate-100 font-bold text-right py-2 px-3 text-green-800">{{ formatCurrency(totals.total) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- Notes -->
        <div v-if="notes || hasTaxIncludedItems" class="mb-3 p-3 bg-gray-50 border border-gray-200 rounded-md">
            <h3 class="text-xs font-bold text-gray-700 mb-1">note</h3>
                <p class="text-xs text-gray-600 whitespace-pre-line leading-relaxed">{{ notes }}</p>
            <p v-if="hasTaxIncludedItems" class="text-xs text-amber-700 mt-2 font-medium">
                * Harga pokok pada item tertentu sudah termasuk PPN (harga neto).
            </p>
        </div>

        <!-- Signature Block -->
        <div class="grid grid-cols-3 gap-8 mt-10">
            <div v-for="(sig, i) in signatures" :key="i" class="text-center">
                <div class="h-24"></div>
                <p class="text-sm text-gray-600 border-t border-gray-300 pt-2">{{ signLabels[i] || 'Mengetahui,' }}</p>
                <p class="text-sm font-medium text-gray-900 mt-4">{{ sig }}</p>
            </div>
        </div>

        <!-- Footer -->
        <div class="mt-10 text-center text-[10px] text-gray-400 border-t border-gray-200 pt-4">
            <p>Dicetak pada: {{ printDate }} | ERP PROCUREMENT</p>
            <p>{{ footerNote }}</p>
        </div>
    </div>
</template>

<style scoped>
    .a4-sheet {
        width: 210mm;
        min-height: 297mm;
        padding: 15mm 20mm;
        box-sizing: border-box;
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        background: white;
    }

    .no-print { display: block; }
    .print-only { display: none; }

    /* Mode hitam: semua teks pada lembar A4 dicetak hitam pekat. */
    .a4-sheet.mono,
    .a4-sheet.mono * { color: #000 !important; }
    .a4-sheet.mono thead { background: #ffffff !important; }
    .a4-sheet.mono thead th { border-color: #000 !important; font-weight: 700; }
    .a4-sheet.mono .border-green-800,
    .a4-sheet.mono .border-green-200,
    .a4-sheet.mono .border-green-700 { border-color: #000 !important; }
    .a4-sheet.mono .bg-green-50,
    .a4-sheet.mono .bg-green-700,
    .a4-sheet.mono .bg-gray-50,
    .a4-sheet.mono .bg-gray-100,
    .a4-sheet.mono .bg-slate-100 { background: #ffffff !important; }
    /* Rapikan jarak antarbagian dan baris metadata di seluruh dokumen cetak. */
    .a4-sheet .mb-6 { margin-bottom: 0.75rem; }
    .a4-sheet .mb-4 { margin-bottom: 0.5rem; }
    .a4-sheet .mb-3 { margin-bottom: 0.375rem; }
    .a4-sheet .grid { row-gap: 0.375rem; }
    .a4-sheet .print-meta-grid { column-gap: 0.75rem; row-gap: 0.125rem; }
    .a4-sheet .print-meta-grid table { border-collapse: collapse; line-height: 1.2; }
    .a4-sheet .print-meta-grid td { padding-top: 1px; padding-bottom: 1px; border: none !important; }
    /* Sel dan garis tabel harus mengikuti lebar kolom, bukan memaksa konten melebar. */
    .a4-sheet table { width: 100%; border-collapse: collapse; border-spacing: 0; }
    .a4-sheet table th,
    .a4-sheet table td {
        box-sizing: border-box;
        min-width: 0;
        overflow-wrap: anywhere;
        word-break: normal;
        vertical-align: top;
        border: 1px solid #6b7280;
    }
    /* Tabel quotation 7 kolom dirapatkan, teks angka panjang boleh membungkus. */
    .a4-sheet.mono table { font-size: 11px; }
    .a4-sheet.mono table th,
    .a4-sheet.mono table td { padding: 5px 4px; }
    .a4-sheet.mono table td.text-right,
    .a4-sheet.mono table th.text-right { white-space: normal; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .a4-sheet.mono table td.text-center { overflow-wrap: anywhere; }
    .a4-sheet.mono .overflow-x-auto { overflow: visible; }

    @media print {
        .no-print { display: none !important; }
        .print-only { display: block !important; }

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

        img { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; max-width: 100% !important; }
    }
</style>