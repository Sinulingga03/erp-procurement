<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({
    quotation: Object,
    totals: { type: Object, default: null },
})

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'
const formatCurrency = (amount) => amount ? 'Rp ' + Number(amount).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : 'Rp 0'

const currentRev = props.quotation?.currentRevision?.[0]
const company = currentRev?.company || props.quotation?.company || props.quotation?.request?.company

const items = (currentRev?.items || []).map((qi, i) => ({
    no: qi.line_no ? qi.line_no + (qi.sub_line ? '.' + qi.sub_line : '') : i + 1,
    description: qi.item?.name || qi.item?.code || '-',
    unit: qi.item?.unit?.code || '-',
    qty: qi.quantity ?? 0,
    costPrice: qi.price_option?.cost_price ?? 0,
    price: qi.unit_price ?? 0,
    total: qi.total_price ?? 0,
    remark: (qi.remark || '').toString().trim(),
    price_includes_tax: qi.price_option?.price_includes_tax ?? false,
}))

// Kolom remark hanya muncul bila ada remark yang di-ON-kan untuk dicetak.
const hasRemark = items.some((i) => i.remark !== '')
const remarkLabel = hasRemark ? (props.quotation?.remark_label || 'Remark') : ''

const subtotal = items.reduce((s, i) => s + i.total, 0)
const taxRate = props.totals?.taxRate ?? 11
const taxAmount = props.totals?.taxAmount ?? subtotal * taxRate / 100
const total = props.totals?.total ?? subtotal + taxAmount

const metaLeft = [
    { label: 'Request No', value: props.quotation?.request?.request_number || '-' },
    { label: 'Customer', value: props.quotation?.request?.customer?.name || '-' },
    { label: 'Tanggal Quotation', value: formatDate(props.quotation?.quotation_date) },
    { label: 'Attn:', value: props.quotation?.request?.ordered_by || '-' },
]
const metaRight = [
    { label: 'Kapal / Vessel', value: props.quotation?.request?.vessel?.name || '-' },
    { label: 'Perusahaan', value: company?.name || '-' },
    { label: 'Revision', value: `Rev. ${currentRev?.revision_number || 1}` },
    { label: 'Status', value: props.quotation?.status || 'draft' },
]

const references = []
if (props.quotation?.request?.request_number) references.push({ label: 'Request No', value: props.quotation.request.request_number })
</script>

<template>
    <PrintDocument
        :company="company"
        title="Quotation"
        subtitle="Penawaran Harga"
        :docNumber="quotation?.quotation_number || '-'"
        :docDate="quotation?.quotation_date"
        :status="quotation?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :remark-label="remarkLabel"
        monochrome
        :totals="{ subtotal, taxRate, taxAmount, total }"
        :notes="quotation?.notes"
        :references="references"
        :signatures="['approval', 'PIC', 'Attn']"
        :signLabels="['Mengetahui,', 'Dibuat Oleh,', 'Diterima Oleh,']"
    />
</template>