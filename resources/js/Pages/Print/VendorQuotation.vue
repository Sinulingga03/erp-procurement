<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ vendorQuotation: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const currentRev = props.vendorQuotation?.currentRevision?.[0]
const items = (currentRev?.items || []).map((qi, i) => ({
    no: i + 1,
    description: qi.item?.name || qi.item?.code || '-',
    unit: qi.item?.unit?.code || '-',
    qty: qi.quantity ?? 0,
    costPrice: qi.price_option?.cost_price ?? 0,
    price: qi.unit_price ?? 0,
    total: qi.total_price ?? (Number(qi.quantity || 0) * Number(qi.unit_price || 0)),
    price_includes_tax: qi.price_option?.price_includes_tax ?? false,
}))

const subtotal = items.reduce((s, i) => s + i.total, 0)
const total = currentRev?.total_amount ? Number(currentRev.total_amount) : subtotal

const metaLeft = [
    { label: 'Vendor', value: props.vendorQuotation?.vendor?.name || '-', bold: true },
    { label: 'PR Ref', value: props.vendorQuotation?.vendorPr?.pr_number || '-' },
    { label: 'Tanggal Quotation', value: formatDate(props.vendorQuotation?.quotation_date) },
]
const metaRight = [
    { label: 'Revisi', value: `Rev. ${props.vendorQuotation?.current_revision || 1}` },
    { label: 'Customer Ref', value: props.vendorQuotation?.vendorPr?.customerPo?.customer?.name || '-' },
    { label: 'Status', value: props.vendorQuotation?.status || 'draft' },
]
</script>

<template>
    <PrintDocument
        title="Vendor Quotation"
        subtitle="Surat Penawaran Harga dari Vendor"
        :docNumber="vendorQuotation?.quotation_number || '-'"
        :docDate="vendorQuotation?.quotation_date"
        :status="vendorQuotation?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, total }"
        :notes="currentRev?.revision_reason"
        :signatures="['Manajer Pengadaan', 'Buyer / Staff Procurement', 'Perwakilan Vendor']"
        :signLabels="['Disetujui Oleh,', 'Diterima & Dicek,', 'Vendor Pengirim,']"
    />
</template>