<script setup>
import { computed, onMounted } from 'vue'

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

const formatCurrencyInt = (amount) => {
    if (!amount) return 'Rp 0'
    return 'Rp ' + Math.round(Number(amount)).toLocaleString('id-ID')
}

const formatDate = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' })
}

const formatDateShort = (date) => {
    if (!date) return '-'
    return new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

// Lead time formatting
const formatLeadTime = (value, unit = 'hari') => {
    if (!value || value === '-' || value === '') return ''
    const divisor = unit === 'minggu' ? 7 : (unit === 'bulan' ? 30 : 1)
    const amount = Number(value) / divisor
    return amount.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).replace(',', '.') + ' ' + unit
}

// Variance calculation
const getPriceVariance = (item, currentOpt) => {
    const otherPrices = item.options
        .filter(opt => opt.id !== currentOpt.id && opt.dpp > 0)
        .map(opt => opt.dpp)
    
    if (otherPrices.length === 0) return null
    
    const basePrice = Math.min(...otherPrices)
    const currentPrice = currentOpt.dpp
    
    if (currentPrice <= 0 || basePrice <= 0) return null
    
    const variancePct = ((currentPrice - basePrice) / basePrice) * 100
    return {
        percentage: variancePct,
        isHigher: variancePct > 0,
        isBase: variancePct === 0,
        referencePrice: basePrice
    }
}

// Get variance class for styling
const getVarianceClass = (variance) => {
    if (!variance) return ''
    if (variance.isBase) return 'var-base'
    if (variance.percentage <= 15) return 'var-low'
    if (variance.percentage <= 50) return 'var-med'
    return 'var-high'
}

const getVarianceText = (variance) => {
    if (!variance) return '-'
    if (variance.isBase) return 'Base'
    const sign = variance.isHigher ? '+' : ''
    return sign + variance.percentage.toFixed(0) + '%'
}

// Computed for category groups
const categories = computed(() => Object.keys(props.grouped || {}))

// Grand totals
const grandTotal = computed(() => {
    return props.items.reduce((sum, item) => {
        const selected = item.options.find(opt => opt.is_selected)
        return sum + (selected?.total_price || 0)
    }, 0)
})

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

// Category subtotal
const getCategorySubtotal = (catItems) => {
    return catItems.reduce((sum, item) => {
        const selected = item.options.find(opt => opt.is_selected)
        return sum + (selected?.total_price || 0)
    }, 0)
}

// Copy to clipboard functions
const copyToClipboard = async (text, successMsg) => {
    try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            await navigator.clipboard.writeText(text)
            copyStatus.value = successMsg
        } else {
            legacyCopy(text)
            copyStatus.value = successMsg
        }
    } catch (e) {
        legacyCopy(text)
        copyStatus.value = 'Gagal menyalin. Blok teks lalu Ctrl+C.'
    }
}

const legacyCopy = (text) => {
    const ta = document.createElement('textarea')
    ta.value = text
    ta.setAttribute('readonly', '')
    ta.style.position = 'fixed'
    ta.style.left = '-9999px'
    document.body.appendChild(ta)
    ta.select()
    let ok = false
    try { ok = document.execCommand('copy') } catch (e) { ok = false }
    document.body.removeChild(ta)
    return ok
}

const copyStatus = ref('Teks siap ditempel ke Excel atau chat.')

const buildTableText = () => {
    const head = ['No', 'Item', 'Kode', 'Spesifikasi', 'Qty', 'Satuan', 'Status Item', 'Lead Time',
                  'Vendor', 'Merek', 'Status Vendor', 'Harga Satuan', 'Diskon (%)', 'Pajak (%)', 'Total (Qty)',
                  'Catatan', 'Lampiran']
    const lines = [head.join('\t')]
    
    for (const category of categories.value) {
        const catItems = props.grouped[category]
        for (const item of catItems) {
            const base = {
                no: String(item.index),
                item: String(item.item_name || '-'),
                code: String(item.item_code || '-'),
                spec: String(item.spec || '-'),
                qty: item.qty,
                unit: String(item.unit || '-'),
                status: item.availability === '-' ? '-' : item.availability.charAt(0).toUpperCase() + item.availability.slice(1),
                lead: formatLeadTime(item.lead_time, item.lead_time_unit)
            }
            
            if (!item.options || item.options.length === 0) {
                lines.push([base.no, base.item, base.code, base.spec, base.qty, base.unit,
                    base.status, base.lead, '-', '-', '-', '0', '0', '0', '0', '-', '-'].join('\t'))
                continue
            }
            
            for (const opt of item.options) {
                const catatan = opt.note && opt.note !== '-' ? String(opt.note) : ''
                const taxIncluded = opt.price_includes_tax ? ' [Termasuk PPN]' : ''
                const file = opt.attachment ? String(opt.attachment.name) : ''
                
                lines.push([
                    base.no, base.item, base.code, base.spec, base.qty, base.unit,
                    base.status, base.lead,
                    opt.vendor !== '-' ? opt.vendor : (opt.label || 'Manual'),
                    opt.brand,
                    opt.availability !== '-' ? (opt.availability.charAt(0).toUpperCase() + opt.availability.slice(1) + 
                        (opt.lead_time_days && opt.lead_time_days !== '-' ? ' ' + formatLeadTime(opt.lead_time_days, opt.lead_time_unit) : '')) : '-',
                    Math.round(opt.dpp || 0),
                    opt.discount_pct || 0,
                    opt.tax_rate ? (opt.tax_rate * 100).toFixed(2) : 0,
                    Math.round(opt.total_price || 0),
                    catatan + taxIncluded,
                    file
                ].join('\t'))
            }
        }
    }
    return lines.join('\r\n')
}

const buildFreeText = () => {
    const out = []
    out.push('RFQ ' + props.request.request_number)
    out.push('Customer : ' + (props.request.customer?.name || '-'))
    out.push('Vessel   : ' + (props.request.vessel?.name || '-'))
    out.push('Tanggal  : ' + formatDateShort(props.today))
    out.push('')
    
    let lastNo = null
    for (const category of categories.value) {
        const catItems = props.grouped[category]
        for (const item of catItems) {
            if (item.index !== lastNo) {
                if (lastNo !== null) out.push('')
                out.push(item.index + '. ' + (item.item_name || '-') + (item.item_code && item.item_code !== '-' ? ' [' + item.item_code + ']' : ''))
                if (item.spec && item.spec !== '-') out.push('   Spesifikasi: ' + item.spec)
                out.push('   Qty: ' + item.qty + ' ' + (item.unit || '-') 
                    + ' | Status: ' + (item.availability === '-' ? '-' : item.availability.charAt(0).toUpperCase() + item.availability.slice(1))
                    + (item.lead_time && item.lead_time !== '-' ? ' | Lead time: ' + formatLeadTime(item.lead_time, item.lead_time_unit) : ''))
                lastNo = item.index
            }
            
            if (!item.options || item.options.length === 0) {
                out.push('   - Belum ada opsi harga vendor untuk item ini.')
                continue
            }
            
            for (const opt of item.options) {
                let line = '   - ' + (opt.vendor !== '-' ? opt.vendor : (opt.label || 'Manual')) 
                    + ' | ' + opt.brand 
                    + ' | ' + (opt.availability !== '-' ? opt.availability.charAt(0).toUpperCase() + opt.availability.slice(1) + 
                        (opt.lead_time_days && opt.lead_time_days !== '-' ? ' ' + formatLeadTime(opt.lead_time_days, opt.lead_time_unit) : '') : '-')
                    + ' | ' + formatCurrencyInt(opt.dpp)
                
                if (opt.discount_pct > 0) {
                    line += ' - Diskon ' + (opt.discount_pct % 1 === 0 ? opt.discount_pct : opt.discount_pct.toFixed(2)) + '%'
                }
                if (opt.tax_rate > 0) {
                    line += ' + PPN ' + ((opt.tax_rate * 100) % 1 === 0 ? (opt.tax_rate * 100) : (opt.tax_rate * 100).toFixed(2)) + '%'
                }
                if (opt.price_includes_tax) {
                    line += ' [Termasuk PPN]'
                }
                line += ' | Total ' + formatCurrencyInt(opt.total_price)
                if (opt.is_selected) {
                    line = line.replace('   - ', '   - [DIPILIH] ')
                }
                out.push(line)
                if (opt.note && opt.note !== '-') out.push('     Catatan: ' + opt.note)
                if (opt.attachment) out.push('     Lampiran: ' + opt.attachment.name)
            }
        }
    }
    return out.join('\n')
}

const copyRfqText = () => {
    copyToClipboard(buildFreeText(), 'Teks RFQ tersalin. Tempel ke WhatsApp/email.')
}

const copyRfqTable = () => {
    copyToClipboard(buildTableText(), 'Tabel tersalin. Tempel ke Excel (Ctrl+V).')
}

// Copy image to clipboard
const copyImage = async (srcOrBtn) => {
    let src = typeof srcOrBtn === 'string' ? srcOrBtn : null
    if (!src) {
        const box = srcOrBtn?.closest?.('.att-wrap, .option-attachment')
        const img = box ? box.querySelector('.att-thumb') : null
        if (!img) {
            copyStatus.value = 'Gambar lampiran tidak ditemukan.'
            return
        }
        src = img.getAttribute('data-copy-src') || img.src
    }
    
    const fallback = () => {
        window.open(src, '_blank', 'noopener')
        copyStatus.value = 'Clipboard gambar diblokir. Gambar dibuka di tab baru, klik kanan lalu Copy image.'
    }
    
    if (!navigator.clipboard || !window.ClipboardItem || !window.createImageBitmap) {
        fallback()
        return
    }
    
    try {
        const res = await fetch(src)
        const blob = await res.blob()
        const bmp = await createImageBitmap(blob)
        const canvas = document.createElement('canvas')
        canvas.width = bmp.width
        canvas.height = bmp.height
        canvas.getContext('2d').drawImage(bmp, 0, 0)
        const png = await new Promise(resolve => canvas.toBlob(resolve, 'image/png'))
        if (!png) throw new Error('encode-failed')
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': png })])
        copyStatus.value = 'Gambar lampiran tersalin. Tempel ke Word/WhatsApp.'
    } catch (e) {
        fallback()
    }
}

import { ref } from 'vue'
</script>

<template>
    <div class="a4-sheet">
        <!-- Header Table -->
        <table class="header-table">
            <tr>
                <td style="width: 62%;">
                    <div class="company-name">{{ company?.name || 'PT SILLO GROUP' }}</div>
                    <div class="company-meta">
                        <div v-if="company?.address">{{ company.address }}</div>
                        <div v-if="company?.phone">Telp: {{ company.phone }} <span v-if="company?.email"> | </span></div>
                        <div v-if="company?.email">{{ company.email }}</div>
                    </div>
                </td>
                <td style="width: 38%;">
                    <div class="doc-title">Pembanding Harga Vendor</div>
                    <div class="doc-sub">Request for Quotation (RFQ)</div>
                    <div class="doc-no">No: RFQ-{{ request.request_number }}</div>
                    <div class="doc-sub">Tanggal: {{ formatDate(today) }}</div>
                </td>
            </tr>
        </table>

        <div class="rule"></div>

        <!-- Customer Grid -->
        <div class="customer-grid">
            <div class="customer-cell">
                <div class="cust-label">Customer</div>
                <div class="cust-value">{{ request.customer?.name || '-' }}</div>
            </div>
            <div class="customer-cell">
                <div class="cust-label">Kapal / Vessel</div>
                <div class="cust-value">{{ request.vessel?.name || request.vessel_name_custom || '-' }}</div>
            </div>
            <div class="customer-cell">
                <div class="cust-label">PIC</div>
                <div class="cust-value">{{ rfqPic?.name || request.pic?.name || '-' }}</div>
            </div>
            <div class="customer-cell">
                <div class="cust-label">Tgl Request</div>
                <div class="cust-value">{{ request.request_date ? formatDateShort(request.request_date) : '-' }}</div>
            </div>
        </div>

        <!-- Summary Dashboard -->
        <div class="summary-dash">
            <div class="summary-card">
                <div class="sum-label">Total Value</div>
                <div class="sum-value">{{ formatCurrencyInt(summary.total_value) }}</div>
                <div class="sum-sub">{{ summary.total_items }} items terpilih</div>
            </div>
            <div class="summary-card">
                <div class="sum-label">Total Items</div>
                <div class="sum-value">{{ summary.total_items }}</div>
                <div class="sum-sub">{{ categories.length }} kategori</div>
            </div>
            <div class="summary-card">
                <div class="sum-label">Vendor Terlibat</div>
                <div class="sum-value">{{ summary.vendor_count }}</div>
                <div class="sum-sub">Pembanding harga</div>
            </div>
            <div class="summary-card">
                <div class="sum-label">Largest Item</div>
                <div class="sum-value">{{ summary.largest_item ? formatCurrencyInt(summary.largest_item.total) : '-' }}</div>
                <div class="sum-sub">{{ summary.largest_item ? 'Item #' + summary.largest_item.index : 'N/A' }}</div>
            </div>
        </div>

        <!-- Items by Category -->
        <div v-for="(category, catIdx) in categories" :key="category" class="category-section">
            <div class="section-title">{{ category }} (Bagian {{ catIdx + 1 }} dari {{ categories.length }})</div>
            
            <div v-for="item in grouped[category]" :key="item.index" class="item">
                <!-- Item Header -->
                <table class="item-head">
                    <tr>
                        <td class="item-no">{{ item.index }}.</td>
                        <td>
                            <span class="item-name">{{ item.item_name || '-' }}</span>
                            <span class="item-sub"> [{{ item.item_code }}]</span>
                            <div v-if="item.spec && item.spec !== '-'" class="item-sub">Spec: {{ item.spec }}</div>
                            <div v-if="item.remark" class="item-sub">Keterangan: {{ item.remark }}</div>
                        </td>
                        <td style="width: 85px; text-align: right;">
                            <span class="item-sub">Qty</span><br>
                            <strong>{{ Number(item.qty).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) }} {{ item.unit }}</strong>
                        </td>
                        <td style="width: 110px; text-align: right;">
                            <span class="pill" :class="item.availability?.toLowerCase() === 'indent' ? 'pill-indent' : 'pill-ready'">
                                {{ item.availability ? item.availability.charAt(0).toUpperCase() + item.availability.slice(1) : '-' }}
                            </span>
                            <div v-if="item.availability?.toLowerCase() === 'indent' && item.lead_time && item.lead_time !== '-'" class="item-sub">
                                {{ formatLeadTime(item.lead_time, item.lead_time_unit) }}
                            </div>
                        </td>
                    </tr>
                </table>

                <!-- Comparison Table -->
                <table v-if="item.options && item.options.length" class="cmp">
                    <thead>
                        <tr>
                            <th style="width: 13%;">Vendor</th>
                            <th style="width: 7%;">Merek</th>
                            <th style="width: 8%;">Status</th>
                            <th class="center" style="width: 12%;">Harga Pokok (Satuan)</th>
                            <th class="center" style="width: 7%;">Disc%</th>
                            <th class="center" style="width: 12%;">Harga Stlh Disc</th>
                            <th class="center" style="width: 15%;">Total Harga PPN (12%, 11%, 10%)</th>
                            <th class="center" style="width: 14%;">Grand Total</th>
                            <th style="width: 12%;">Catatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(opt, optIdx) in item.options" :key="optIdx" 
                            :class="[opt.is_selected ? 'chosen' : (optIdx % 2 ? 'alt' : '')]">
                            <td>
                                {{ opt.vendor !== '-' ? opt.vendor : (opt.label || 'Manual') }}
                                <span v-if="opt.is_selected" class="tag-sel">DIPILIH</span>
                            </td>
                            <td>{{ opt.brand }}</td>
                            <td>
                                <span>{{ opt.availability === '-' ? '-' : opt.availability.charAt(0).toUpperCase() + opt.availability.slice(1) }}</span>
                                <span v-if="opt.availability?.toLowerCase() === 'indent' && opt.lead_time_days && opt.lead_time_days !== '-'" class="item-sub">
                                    {{ formatLeadTime(opt.lead_time_days, opt.lead_time_unit) }}
                                </span>
                            </td>
                            <td class="center">{{ formatCurrencyInt(opt.base_cost || 0) }}</td>
                            <td class="center">
                                <span v-if="opt.discount_pct > 0">{{ (opt.discount_pct % 1 === 0 ? opt.discount_pct : opt.discount_pct.toFixed(2)) }}%</span>
                                <span v-else>-</span>
                            </td>
                            <td class="center">{{ opt.discount_pct > 0 ? formatCurrencyInt(opt.dpp) : '' }}</td>
                            <td class="center">
                                <span v-if="opt.tax_rate > 0">
                                    {{ ((opt.tax_rate * 100) % 1 === 0 ? (opt.tax_rate * 100) : (opt.tax_rate * 100).toFixed(2)) }}%
                                    {{ opt.price_includes_tax ? ' [Termasuk PPN]' : '' }}
                                </span>
                                <span v-else>-</span>
                            </td>
                            <td class="center">{{ formatCurrencyInt(opt.total_price) }}</td>
                            <td class="option-note-cell">
                                <div v-if="opt.note && opt.note !== '-'" class="option-note">{{ opt.note }}</div>
                                <span v-if="opt.price_includes_tax" class="tax-note">[Termasuk PPN]</span>
                                <div v-if="opt.attachment" class="option-attachment att-wrap">
                                    <template v-if="opt.attachment.is_image && (opt.attachment.data_uri || opt.attachment.url)">
                                        <a :href="opt.attachment.data_uri || opt.attachment.url" target="_blank" rel="noopener noreferrer" class="attachment-link">
                                            <img :src="opt.attachment.data_uri || opt.attachment.url" :alt="opt.attachment.name" class="attachment-thumb" loading="lazy">
                                            <span>{{ opt.attachment.name }}</span>
                                        </a>
                                    </template>
                                    <a v-else-if="opt.attachment.url" :href="opt.attachment.url" target="_blank" rel="noopener noreferrer" class="attachment-link">
                                        <span class="attachment-icon" aria-hidden="true">📎</span>
                                        <span>{{ opt.attachment.name }}</span>
                                        <span v-if="opt.attachment.size" class="attachment-size">({{ Math.max(1, Math.round(opt.attachment.size / 1024)) }} KB)</span>
                                    </a>
                                    <span v-else class="attachment-link"><span class="attachment-icon" aria-hidden="true">📎</span>{{ opt.attachment.name }}</span>
                                </div>
                                <div v-if="opt.attachment?.url" class="attachment-actions no-print">
                                    <button v-if="opt.attachment.is_image && opt.attachment.data_uri" type="button" class="btn-mini" @click="copyImage(opt.attachment.data_uri)">Salin Gambar</button>
                                    <a class="btn-mini" :href="opt.attachment.data_uri || opt.attachment.url" :download="opt.attachment.name" target="_blank" rel="noopener noreferrer">Unduh</a>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-else class="empty-opt" style="margin-left:16px;">Belum ada opsi harga vendor untuk item ini.</div>
            </div>

            <!-- Category Subtotal -->
            <table class="cmp">
                <tbody>
                    <tr class="subtotal-row">
                        <td colspan="7">Subtotal {{ category }} ({{ grouped[category].length }} items)</td>
                        <td class="center" style="font-size: 9px;">{{ formatCurrencyInt(getCategorySubtotal(grouped[category])) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Request Notes -->
        <div v-if="request.notes" class="request-notes no-print">
            <strong>Catatan Request:</strong> {{ request.notes }}
        </div>

        <!-- Grand Total -->
        <table class="cmp" style="margin-top: 10px;">
            <tbody>
                <tr class="grand-row">
                    <td colspan="7">GRAND TOTAL ({{ summary.total_items }} items)</td>
                    <td class="center" style="font-size: 12px;">{{ formatCurrencyInt(grandTotal) }}</td>
                </tr>
            </tbody>
        </table>

        <!-- Signatures -->
        <table class="sign-table">
            <tr>
                <td>
                    <div class="sign-role">Dibuat Oleh,</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">{{ request.pic?.name || 'PIC Procurement' }}</div>
                    <div class="sign-role">PIC Procurement</div>
                </td>
                <td>
                    <div class="sign-role">Diperiksa Oleh,</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">Admin</div>
                    <div class="sign-role">Admin</div>
                </td>
                <td>
                    <div class="sign-role">Disetujui Oleh,</div>
                    <div class="sign-space"></div>
                    <div class="sign-line">Manajemen Purchasing</div>
                    <div class="sign-role">Approval</div>
                </td>
            </tr>
        </table>

        <div class="footnote">
            Dokumen ini merupakan rekap pembanding harga dari beberapa vendor untuk diteruskan ke Admin
            sebagai dasar penyusunan quotation (RFQ). Harga ditampilkan sesuai input PIC; markup penjualan
            belum diterapkan pada tahap ini.
        </div>
    </div>

    <!-- Print controls (fixed) -->
    <div class="print-controls no-print">
        <button @click="copyRfqText" class="copy-btn">Salin semua teks</button>
        <button @click="copyRfqTable" class="copy-btn">Salin tabel item</button>
        <button @click="printPage" class="print-btn">Cetak / Simpan PDF</button>
        <a :href="`${route('print.request-rfq', request.id)}?format=pdf`" target="_blank" class="pdf-btn">Download PDF</a>
        <span v-if="copyStatus" class="copy-status" aria-live="polite">{{ copyStatus }}</span>
    </div>
</template>

<style scoped>
/* Toolbar */
.toolbar {
    position: sticky;
    top: 0;
    z-index: 20;
    display: flex;
    align-items: center;
    gap: 5px;
    flex-wrap: wrap;
    background: #0F5C4D;
    color: #fff;
    padding: 5px 7px;
    margin-bottom: 8px;
    border-radius: 3px;
    font-family: 'Segoe UI', Arial, sans-serif;
    font-size: 10px;
}
.toolbar .tb-title { font-weight: bold; margin-right: 5px; }
.toolbar button {
    font-family: inherit;
    font-size: 10px;
    padding: 3px 8px;
    border: 1px solid #fff;
    border-radius: 3px;
    background: #fff;
    color: #0B4A3D;
    font-weight: bold;
    cursor: pointer;
}
.toolbar button:hover { background: #DDF0E8; }
.toolbar .tb-msg { font-size: 9px; opacity: .95; margin-left: auto; }

/* A4 Sheet - Landscape */
.a4-sheet {
    width: 297mm;
    min-height: 210mm;
    padding: 10mm 12mm;
    box-sizing: border-box;
    font-family: 'DejaVu Sans', Arial, sans-serif;
    font-size: 8.5px;
    color: #1a1a1a;
    background: white;
    margin: 0 auto;
}

* { box-sizing: border-box; }

/* Header Table */
.header-table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
.header-table td { vertical-align: top; padding: 0; }
.company-name { font-size: 14px; font-weight: bold; letter-spacing: .3px; color: #0F5C4D; }
.company-meta { font-size: 7.5px; color: #4a4a4a; line-height: 1.4; }
.doc-title {
    font-size: 12px; font-weight: bold; text-align: right;
    text-transform: uppercase; letter-spacing: .4px;
}
.doc-sub { font-size: 7.5px; text-align: right; color: #555; margin-top: 1px; }
.doc-no { font-size: 9.5px; text-align: right; margin-top: 2px; font-weight: bold; }
.rule { border-top: 2px solid #0F5C4D; margin: 4px 0 6px; }

/* Customer Grid */
.customer-grid { 
    display: table; width: 100%; margin-bottom: 7px; 
    border-collapse: separate; border-spacing: 4px 0;
}
.customer-cell { 
    display: table-cell; width: 25%; 
    background: #F7FAF9; border: 1px solid #cfd8d5; border-radius: 3px;
    padding: 4px 6px; vertical-align: top;
}
.cust-label { font-size: 7px; color: #666; text-transform: uppercase; letter-spacing: .4px; }
.cust-value { font-weight: bold; font-size: 8.5px; margin-top: 1px; }

/* Summary Dashboard */
.summary-dash { 
    display: table; width: 100%; margin-bottom: 8px;
    border-collapse: separate; border-spacing: 5px 0;
}
.summary-card { 
    display: table-cell; width: 25%;
    background: linear-gradient(135deg, #EAF5F0 0%, #F7FAF9 100%);
    border: 1px solid #A2D3C2; border-radius: 4px;
    padding: 6px 8px; text-align: center;
}
.sum-label { font-size: 7px; color: #0B4A3D; text-transform: uppercase; letter-spacing: .5px; margin-bottom: 3px; }
.sum-value { font-size: 16px; font-weight: bold; color: #0F5C4D; line-height: 1.1; }
.sum-sub { font-size: 6.5px; color: #555; margin-top: 2px; }

/* Section Title */
.section-title {
    font-size: 10px; font-weight: bold; margin: 8px 0 5px;
    padding: 4px 6px; background: #0F5C4D; color: #fff;
    border-radius: 3px; text-transform: uppercase; letter-spacing: .3px;
}

/* Item Block */
.item { margin-bottom: 6px; page-break-inside: avoid; }
.item-head { width: 100%; border-collapse: collapse; margin-bottom: 2px; }
.item-head td { padding: 2px 4px; font-size: 8px; vertical-align: top; }
.item-no { width: 16px; font-weight: bold; color: #0B4A3D; }
.item-name { font-weight: bold; font-size: 9px; }
.item-sub { color: #555; font-size: 7.5px; }
.pill {
    display: inline-block; padding: 1px 5px; border-radius: 7px;
    font-size: 7px; font-weight: bold;
}
.pill-ready { background: #DDF0E8; color: #0B4A3D; border: 1px solid #A2D3C2; }
.pill-indent { background: #FBE9CC; color: #6B3F05; border: 1px solid #E7C88F; }

/* Comparison Table */
.cmp { width: 100%; border-collapse: collapse; margin-left: 16px; }
.cmp th {
    background: #0F5C4D; color: #fff; font-size: 7px; font-weight: bold;
    padding: 2.5px 3px; border: 1px solid #0F5C4D; text-align: left;
    text-transform: uppercase; letter-spacing: .2px;
}
.cmp td {
    font-size: 7.5px; padding: 2.5px 3px; border: 1px solid #cfd8d5;
    vertical-align: top;
}
.cmp tr.alt td { background: #F7FAF9; }
.cmp tr.chosen td { background: #EAF5F0; font-weight: bold; }
.num { text-align: right; white-space: nowrap; }
.center { text-align: center; }
.muted { color: #777; }
.tag-sel {
    display: inline-block; font-size: 6.5px; font-weight: bold;
    background: #0F5C4D; color: #fff; padding: 0 3px; border-radius: 2px;
    margin-left: 3px;
}

/* Option label in item header */
.opt-label {
    font-size: 6.5px;
    padding: 1px 0;
    line-height: 1.3;
    border-bottom: 1px dashed #e0e0e0;
}
.opt-label:last-child { border-bottom: none; }
.opt-selected { background: #EAF5F0; }
.tag-sel-mini {
    display: inline-block; font-size: 5.5px; font-weight: bold;
    background: #0F5C4D; color: #fff; padding: 0 2px; border-radius: 2px;
    margin-left: 3px;
}
.opt-note {
    display: block; font-size: 5.5px; color: #92400E;
    margin-top: 1px; font-style: italic;
}
.opt-att {
    display: block; font-size: 5.5px; color: #0B4A3D;
    margin-top: 1px; font-weight: bold;
}

/* Variance Badge */
.var-badge {
    display: inline-block; padding: 2px 4px; border-radius: 3px;
    font-size: 6.5px; font-weight: bold;
}
.var-base { background: #E0E0E0; color: #555; }
.var-low { background: #DDF0E8; color: #0B4A3D; }
.var-med { background: #FEF3C7; color: #92400E; }
.var-high { background: #FEE2E2; color: #991B1B; }

/* Tax Indicator */
.tax-note {
    display: inline-block; font-size: 6px; font-weight: bold;
    background: #FEF3C7; color: #92400E; padding: 1px 4px;
    border-radius: 2px; margin-left: 4px; border: 1px solid #FDE68A;
}

.note-text {
    display: block;
    margin-bottom: 2px;
}

/* Subtotal Row */
.subtotal-row {
    background: #E8F4F1; font-weight: bold; border-top: 2px solid #0F5C4D;
}
.subtotal-row td { padding: 5px 4px; font-size: 8.5px; }

/* Grand Total */
.grand-row {
    background: #0F5C4D; color: #fff; font-weight: bold; font-size: 10px;
}
.grand-row td { padding: 7px 4px; }

/* Attachment */
.att-thumb { max-width: 80px; max-height: 55px; border: 1px solid #cfd8d5; border-radius: 2px; }
.att-file { font-size: 6.5px; color: #0B4A3D; font-weight: bold; word-break: break-all; }
.att-wrap { margin-top: 2px; }
.att-actions { margin-top: 2px; display: flex; gap: 2px; flex-wrap: wrap; }
.btn-mini {
    font-family: inherit; font-size: 6px; line-height: 1;
    padding: 2px 4px; border: 1px solid #0F5C4D; border-radius: 2px;
    background: #fff; color: #0B4A3D; cursor: pointer; text-decoration: none;
    display: inline-block;
}
.btn-mini:hover { background: #EAF5F0; }
.option-note-cell { vertical-align: top; padding: 2px 3px; font-size: 7px; }
.option-note { color: #34423B; white-space: pre-wrap; overflow-wrap: anywhere; margin-bottom: 2px; }
.option-attachment { margin-top: 2px; }
.attachment-link { display: inline-flex; align-items: center; gap: 3px; color: #0F5C4D; text-decoration: underline; overflow-wrap: anywhere; }
.attachment-icon { font-size: 8px; text-decoration: none; }
.attachment-size { color: #66736D; text-decoration: none; font-size: 6px; }
.attachment-thumb { max-width: 60px; max-height: 40px; object-fit: cover; border: 1px solid #CFD8D5; border-radius: 2px; display: block; margin-bottom: 1px; }
.attachment-actions { margin-top: 2px; display: flex; gap: 2px; flex-wrap: wrap; }
.tax-note { color: #66736D; font-size: 6px; display: block; margin-top: 1px; }
.empty-opt { font-size: 7.5px; color: #888; font-style: italic; padding: 3px 4px; }

/* Request Notes */
.request-notes { margin-top: 7px; font-size: 8px; }

/* Signatures */
.sign-table { width: 100%; border-collapse: collapse; margin-top: 10px; page-break-inside: avoid; }
.sign-table td { width: 33.33%; text-align: center; font-size: 7.5px; padding-top: 3px; }
.sign-space { height: 35px; }
.sign-line { border-top: 1px solid #333; margin: 0 15px; padding-top: 2px; font-weight: bold; }
.sign-role { font-size: 7px; color: #666; }
.footnote { margin-top: 6px; font-size: 6.5px; color: #777; line-height: 1.35; }

/* Print Controls */
.print-controls {
    position: fixed;
    bottom: 1rem;
    right: 1rem;
    z-index: 50;
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
    align-items: center;
}
.print-btn, .pdf-btn, .copy-btn {
    padding: 0.5rem 1rem;
    border-radius: 0.375rem;
    font-weight: 500;
    cursor: pointer;
    border: none;
    transition: all 0.2s;
    font-size: 14px;
}
.print-btn { background: #15803d; color: white; }
.print-btn:hover { background: #166534; }
.pdf-btn { background: #dc2626; color: white; text-decoration: none; display: inline-block; }
.pdf-btn:hover { background: #b91c1c; }
.copy-btn { background: #0F5C4D; color: white; }
.copy-btn:hover { background: #0B4A3D; }
.copy-status {
    font-size: 11px;
    color: #0F5C4D;
    background: #EAF5F0;
    padding: 0.5rem 0.75rem;
    border-radius: 0.375rem;
    max-width: 200px;
}

/* Print styles */
@media print {
    .no-print { display: none !important; }
    .a4-sheet { margin: 0; padding: 10mm 12mm; box-shadow: none; page-break-after: always; }
    @page { size: A4 landscape; margin: 0; }
    body { margin: 0; padding: 0; }
    .cmp { font-size: 7px; }
    .cmp th, .cmp td { padding: 2px 2px; }
    .item-head td { padding: 1px 2px; font-size: 7px; }
    .grand-row td { color: #000 !important; font-weight: bold !important; }
}
</style>
