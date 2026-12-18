<script setup>
import { computed } from 'vue'

const props = defineProps({
    request: Object,
    rfqPic: Object,
    company: Object,
    items: Array,
    grouped: Object,
    summary: Object,
    today: String,
})

const printPage = () => window.print()

const formatCurrency = (amount) => {
    if (!amount) return 'Rp 0'
    return 'Rp ' + Number(amount).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}

// Grand total dari semua opsi terpilih
const grandTotal = computed(() => {
    return props.items.reduce((sum, item) => {
        const selected = item.options.find(opt => opt.is_selected)
        return sum + (selected?.total_price || 0)
    }, 0)
})

// Variance calculation: compare each option's cost_price to other vendors' prices for same item
const getPriceVariance = (item, currentOpt) => {
    const otherPrices = item.options
        .filter(opt => opt.id !== currentOpt.id && opt.cost_price > 0)
        .map(opt => opt.cost_price)
    
    if (otherPrices.length === 0) return null
    
    const minOtherPrice = Math.min(...otherPrices)
    const currentPrice = currentOpt.cost_price
    
    if (currentPrice <= 0 || minOtherPrice <= 0) return null
    
    const variancePct = ((currentPrice - minOtherPrice) / minOtherPrice) * 100
    return {
        percentage: variancePct,
        isHigher: variancePct > 0,
        referencePrice: minOtherPrice
    }
}

const grandTotalTax = computed(() => {
    return props.items.reduce((sum, item) => {
        const selected = item.options.find(opt => opt.is_selected)
        return sum + ((selected?.tax || 0) * item.qty)
    }, 0)
})

const grandSubtotal = computed(() => {
    return props.items.reduce((sum, item) => {
        const selected = item.options.find(opt => opt.is_selected)
        return sum + ((selected?.dpp || 0) * item.qty)
    }, 0)
})
</script>

<template>
    <div class="print-controls no-print">
        <button @click="printPage" class="print-btn">
            Cetak / Simpan PDF
        </button>
        <a :href="`/print/request-rfq/${request.id}?format=pdf`" target="_blank" class="pdf-btn">
            Download PDF
        </a>
    </div>

    <div class="a4-sheet">
        <!-- Kop Surat -->
        <div class="kop-surat">
            <div class="header-flex">
                <div v-if="company?.logo" class="logo">
                    <img :src="company.logo" alt="Logo" />
                </div>
                <div v-else class="logo-placeholder">
                    <span>{{ company?.code?.charAt(0) || 'S' }}</span>
                </div>
                <div class="company-info">
                    <h1>{{ company?.name || '-' }}</h1>
                    <p>{{ company?.address || 'Plaza SUA Lt. 8, Jl. TB Simatupang No. 8, Jakarta Selatan' }}</p>
                    <p>NPWP: {{ company?.npwp || '01.234.567.8-012.000' }}</p>
                </div>
            </div>
            <hr class="divider" />
        </div>

        <!-- Document Title -->
        <div class="doc-title">
            <h2>REQUEST FOR QUOTATION (RFQ)</h2>
            <p class="subtitle">Permintaan Penawaran Harga</p>
            <div class="doc-meta">
                <div><span class="label">Nomor:</span> <span class="value">{{ request.request_number }}</span></div>
                <div><span class="label">Tanggal:</span> {{ formatDate(today) }}</div>
            </div>
        </div>

        <!-- Request Info Grid -->
        <div class="info-grid">
            <div>
                <table>
                    <tr><td class="label">Customer</td><td>{{ request.customer?.name || '-' }}</td></tr>
                    <tr><td class="label">Kapal / Vessel</td><td>{{ request.vessel?.name || '-' }}</td></tr>
                    <tr><td class="label">Attn</td><td>{{ request.ordered_by || '-' }}</td></tr>
                </table>
            </div>
            <div>
                <table>
                    <tr><td class="label">PIC</td><td>{{ rfqPic?.name || request.pic?.name || '-' }}</td></tr>
                    <tr><td class="label">Request Date</td><td>{{ formatDate(request.request_date) }}</td></tr>
                    <tr><td class="label">Total Items</td><td class="font-bold">{{ items.length }}</td></tr>
                </table>
            </div>
        </div>

        <!-- Items Table (Responsive dengan Modern Web Guidance) -->
        <div class="table-wrapper" tabindex="0" role="region" aria-label="RFQ Items">
            <table class="rfq-table">
                <caption class="sr-only">Daftar Item RFQ dengan Harga</caption>
                <thead>
                    <tr>
                        <th style="width: 3%">No</th>
                        <th style="width: 15%">Item / Deskripsi</th>
                        <th style="width: 8%">Spesifikasi</th>
                        <th style="width: 5%">Qty</th>
                        <th style="width: 5%">Unit</th>
                        <th style="width: 10%">Vendor</th>
                        <th style="width: 9%">Brand</th>
                        <th style="width: 10%">Harga Pokok<br>(Satuan)</th>
                        <th style="width: 5%">Disc %</th>
                        <th style="width: 10%">Harga Stlh<br>Disc</th>
                        <th style="width: 9%">Total Harga</th>
                        <th style="width: 7%">PPN</th>
                        <th style="width: 10%">Grand Total</th>
                        <th style="width: 9%">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <template v-for="(item, idx) in items" :key="idx">
                        <template v-for="(opt, optIdx) in item.options" :key="`${idx}-${optIdx}`">
                            <tr :class="{ 'selected-row': opt.is_selected }">
                                <!-- No + Item Name (rowspan untuk opsi pertama) -->
                                <td v-if="optIdx === 0" :rowspan="item.options.length" class="text-center item-cell">
                                    {{ item.index }}
                                </td>
                                <td v-if="optIdx === 0" :rowspan="item.options.length" class="item-cell break-words">
                                    <div class="font-medium">{{ item.item_name }}</div>
                                    <div v-if="item.item_code !== '-'" class="text-xs text-gray-600">{{ item.item_code }}</div>
                                </td>
                                <td v-if="optIdx === 0" :rowspan="item.options.length" class="item-cell break-words text-xs">
                                    {{ item.spec }}
                                </td>
                                <td v-if="optIdx === 0" :rowspan="item.options.length" class="text-center item-cell">
                                    {{ item.qty }}
                                </td>
                                <td v-if="optIdx === 0" :rowspan="item.options.length" class="text-center item-cell">
                                    {{ item.unit }}
                                </td>

                                <!-- Vendor -->
                                <td class="break-words">{{ opt.vendor }}</td>
                                
                                <!-- Brand -->
                                <td class="break-words text-xs">{{ opt.brand }}</td>

                                <!-- Harga Pokok per unit (base_cost / qty) -->
                                <td class="text-right">
                                    {{ formatCurrency(opt.base_cost / item.qty) }}
                                    <div v-if="getPriceVariance(item, opt)" class="variance-chip" :class="{ higher: getPriceVariance(item, opt).isHigher, lower: !getPriceVariance(item, opt).isHigher }">
                                        {{ getPriceVariance(item, opt).isHigher ? '+' : '' }}{{ getPriceVariance(item, opt).percentage.toFixed(1) }}%
                                    </div>
                                </td>

                                <!-- Disc % -->
                                <td class="text-center">{{ opt.discount_pct > 0 ? opt.discount_pct + '%' : '-' }}</td>

                                <!-- Harga setelah disc (cost_price per unit) -->
                                <td class="text-right">
                                    {{ formatCurrency(opt.cost_price) }}
                                    <div v-if="getPriceVariance(item, opt)" class="variance-chip" :class="{ higher: getPriceVariance(item, opt).isHigher, lower: !getPriceVariance(item, opt).isHigher }">
                                        {{ getPriceVariance(item, opt).isHigher ? '+' : '' }}{{ getPriceVariance(item, opt).percentage.toFixed(1) }}%
                                    </div>
                                </td>

                                <!-- Total harga (DPP * qty, subtotal sebelum pajak) -->
                                <td class="text-right font-medium">{{ formatCurrency(opt.dpp * item.qty) }}</td>

                                <!-- PPN (tax * qty dengan rate) -->
                                <td class="text-right">
                                    <div v-if="opt.tax_rate > 0">
                                        {{ formatCurrency(opt.tax * item.qty) }}
                                        <div class="text-xs text-gray-600">({{ (opt.tax_rate * 100).toFixed(0) }}%)</div>
                                    </div>
                                    <div v-else>-</div>
                                </td>

                                <!-- Grand Total -->
                                <td class="text-right font-bold">{{ formatCurrency(opt.total_price) }}</td>

                                <!-- Catatan / Over Barang/Jasa -->
                                <td class="text-xs">
                                    <div v-if="opt.note && opt.note !== '-'" class="notes-cell">{{ opt.note }}</div>
                                    <div v-else class="text-gray-400">-</div>
                                </td>
                            </tr>
                        </template>
                        <!-- Remark row (jika ada) -->
                        <tr v-if="item.remark" class="remark-row">
                            <td colspan="14" class="text-xs">
                                <span class="font-medium">Catatan:</span> {{ item.remark }}
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tfoot>
                    <tr class="summary-row">
                        <td colspan="10" class="text-right font-bold">Subtotal (Sebelum PPN)</td>
                        <td colspan="3" class="text-right font-bold">{{ formatCurrency(grandSubtotal) }}</td>
                    </tr>
                    <tr class="summary-row">
                        <td colspan="10" class="text-right font-bold">Total PPN</td>
                        <td colspan="3" class="text-right font-bold">{{ formatCurrency(grandTotalTax) }}</td>
                    </tr>
                    <tr class="grand-total-row">
                        <td colspan="10" class="text-right font-bold">GRAND TOTAL</td>
                        <td colspan="3" class="text-right font-bold text-green-700">{{ formatCurrency(grandTotal) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Notes -->
        <div v-if="request.notes" class="notes-section">
            <h3>Catatan:</h3>
            <p>{{ request.notes }}</p>
        </div>

        <!-- Summary Stats -->
        <div class="summary-stats">
            <div class="stat-card">
                <div class="stat-label">Total Nilai</div>
                <div class="stat-value">{{ formatCurrency(summary.total_value) }}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Jumlah Item</div>
                <div class="stat-value">{{ summary.total_items }}</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Vendor Unik</div>
                <div class="stat-value">{{ summary.vendor_count }}</div>
            </div>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>Dicetak pada: {{ formatDate(today) }} | ERP PROCUREMENT</p>
            <p class="text-xs">Dokumen ini berlaku tanpa tanda tangan basah jika sudah divalidasi digital.</p>
        </div>
    </div>
</template>

<style scoped>
/* Print controls (hidden saat print) */
.print-controls {
    position: fixed;
    top: 1rem;
    right: 1rem;
    z-index: 50;
    display: flex;
    gap: 0.5rem;
}

.print-btn, .pdf-btn {
    padding: 0.5rem 1rem;
    border-radius: 0.375rem;
    font-weight: 500;
    cursor: pointer;
    border: none;
    transition: all 0.2s;
}

.print-btn {
    background: #15803d;
    color: white;
}

.print-btn:hover {
    background: #166534;
}

.pdf-btn {
    background: #dc2626;
    color: white;
    text-decoration: none;
    display: inline-block;
}

.pdf-btn:hover {
    background: #b91c1c;
}

/* A4 Sheet */
.a4-sheet {
    width: 297mm;  /* Landscape A4 width */
    min-height: 210mm;  /* Landscape A4 height */
    padding: 15mm 20mm;
    box-sizing: border-box;
    font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    background: white;
    margin: 0 auto;
    box-shadow: 0 0 10px rgba(0,0,0,0.1);
}

/* Kop Surat */
.kop-surat {
    margin-bottom: 1rem;
}

.header-flex {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    margin-bottom: 1rem;
}

.logo {
    width: 80px;
    height: 80px;
    flex-shrink: 0;
}

.logo img {
    width: 100%;
    height: 100%;
    object-fit: contain;
}

.logo-placeholder {
    width: 80px;
    height: 80px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f3f4f6;
    border-radius: 0.375rem;
}

.logo-placeholder span {
    font-size: 2rem;
    font-weight: bold;
    color: #15803d;
}

.company-info {
    flex: 1;
    text-align: center;
    margin: 0 1rem;
}

.company-info h1 {
    font-size: 1.25rem;
    font-weight: bold;
    color: #14532d;
    margin-bottom: 0.25rem;
}

.company-info p {
    font-size: 0.875rem;
    color: #4b5563;
    margin: 0.125rem 0;
}

.divider {
    border: none;
    border-top: 2px solid #15803d;
    margin-bottom: 1rem;
}

/* Document Title */
.doc-title {
    text-align: center;
    margin-bottom: 1rem;
}

.doc-title h2 {
    font-size: 1.5rem;
    font-weight: bold;
    color: #14532d;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    margin-bottom: 0.25rem;
}

.subtitle {
    font-size: 1rem;
    color: #6b7280;
    margin-bottom: 0.5rem;
}

.doc-meta {
    display: flex;
    justify-content: center;
    gap: 2rem;
    font-size: 0.875rem;
}

.doc-meta .label {
    font-weight: 500;
    color: #6b7280;
}

.doc-meta .value {
    font-weight: bold;
    color: #111827;
}

/* Info Grid */
.info-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    margin-bottom: 1rem;
    font-size: 0.875rem;
}

.info-grid table {
    width: 100%;
    border-collapse: collapse;
}

.info-grid td {
    padding: 0.125rem 0;
    border: none;
}

.info-grid .label {
    font-weight: 500;
    color: #6b7280;
    width: 120px;
}

/* Responsive Table Wrapper */
.table-wrapper {
    overflow-x: auto;
    max-inline-size: 100%;
    container-type: inline-size;
    margin-bottom: 1rem;
}

.rfq-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 0.75rem;
    border: 1px solid #d1d5db;
}

.rfq-table caption {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border-width: 0;
}

.rfq-table thead {
    position: sticky;
    inset-block-start: 0;
    z-index: 2;
    background: #15803d;
    color: white;
}

.rfq-table th {
    padding: 0.5rem 0.375rem;
    text-align: center;
    font-weight: 600;
    border: 1px solid #15803d;
    white-space: normal;
    line-height: 1.2;
}

.rfq-table tbody td {
    padding: 0.375rem 0.375rem;
    border: 1px solid #d1d5db;
    vertical-align: top;
}

.rfq-table .item-cell {
    background: #f9fafb;
}

.rfq-table .selected-row {
    background: #f0fdf4;
}

.rfq-table .selected-row td {
    font-weight: 500;
}

.rfq-table .remark-row td {
    background: #fef3c7;
    padding: 0.5rem;
    font-style: italic;
}

.rfq-table tfoot .summary-row td {
    background: #f9fafb;
    padding: 0.5rem;
    border: 1px solid #d1d5db;
}

.rfq-table tfoot .grand-total-row td {
    background: #dcfce7;
    padding: 0.75rem;
    font-size: 0.875rem;
    border: 2px solid #15803d;
}

/* Notes */
.notes-section {
    background: #fef3c7;
    border: 1px solid #fbbf24;
    border-radius: 0.375rem;
    padding: 0.75rem;
    margin-bottom: 1rem;
}

.notes-section h3 {
    font-size: 0.875rem;
    font-weight: bold;
    margin-bottom: 0.25rem;
}

.notes-section p {
    font-size: 0.875rem;
    white-space: pre-line;
}

/* Summary Stats */
.summary-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 1rem;
    margin-bottom: 1rem;
}

.stat-card {
    background: #f9fafb;
    border: 1px solid #e5e7eb;
    border-radius: 0.375rem;
    padding: 0.75rem;
    text-align: center;
}

.stat-label {
    font-size: 0.75rem;
    color: #6b7280;
    margin-bottom: 0.25rem;
}

.stat-value {
    font-size: 1.125rem;
    font-weight: bold;
    color: #15803d;
}

/* Footer */
.footer {
    margin-top: 2rem;
    padding-top: 1rem;
    border-top: 1px solid #e5e7eb;
    text-align: center;
    font-size: 0.75rem;
    color: #6b7280;
}

/* Print styles */
@media print {
    .no-print {
        display: none !important;
    }

    .a4-sheet {
        margin: 0;
        padding: 10mm 15mm;
        box-shadow: none;
        page-break-after: always;
    }

    @page {
        size: A4 landscape;
        margin: 0;
    }

    body {
        margin: 0;
        padding: 0;
    }

    .rfq-table {
        font-size: 0.65rem;
    }

    .rfq-table th,
    .rfq-table td {
        padding: 0.25rem 0.25rem;
    }
}

/* Utility classes */
.text-center { text-align: center; }
.text-right { text-align: right; }
.text-xs { font-size: 0.75rem; }
.font-medium { font-weight: 500; }
.font-bold { font-weight: 700; }
.break-words { word-wrap: break-word; overflow-wrap: break-word; }
.text-gray-600 { color: #4b5563; }
.text-green-700 { color: #15803d; }
.sr-only {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border-width: 0;
}

/* Variance chips */
.variance-chip {
    display: inline-block;
    font-size: 0.625rem;
    font-weight: 600;
    padding: 0.125rem 0.375rem;
    border-radius: 9999px;
    margin-top: 0.125rem;
    line-height: 1;
    white-space: nowrap;
}
.variance-chip.higher {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
}
.variance-chip.lower {
    background: #f0fdf4;
    color: #15803d;
    border: 1px solid #bbf7d0;
}

/* Notes cell */
.notes-cell {
    background: #fef3c7;
    color: #92400e;
    padding: 0.125rem 0.375rem;
    border-radius: 0.25rem;
    font-style: italic;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
</style>
