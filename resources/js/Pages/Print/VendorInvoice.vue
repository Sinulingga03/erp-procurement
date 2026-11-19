<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ vendorInvoice: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.vendorInvoice?.vendorPo?.items || []).map((pi, i) => ({
    no: i + 1,
    description: pi.item?.name || pi.item?.code || '-',
    unit: pi.item?.unit?.code || '-',
    qty: pi.quantity ?? 0,
    price: pi.unit_price ?? 0,
    total: pi.total_price ?? (Number(pi.quantity || 0) * Number(pi.unit_price || 0)),
}))

const subtotal = items.reduce((s, i) => s + i.total, 0)
const total = Number(props.vendorInvoice?.amount || subtotal)

const metaLeft = [
    { label: 'Vendor', value: props.vendorInvoice?.vendor?.name || '-', bold: true },
    { label: 'Invoice Vendor No', value: props.vendorInvoice?.invoice_number || '-' },
    { label: 'Tgl Invoice', value: formatDate(props.vendorInvoice?.invoice_date) },
]
const metaRight = [
    { label: 'Tgl Diterima', value: formatDate(props.vendorInvoice?.received_date) },
    { label: 'PO Vendor', value: props.vendorInvoice?.vendorPo?.po_number || '-' },
    { label: 'Customer Ref', value: props.vendorInvoice?.vendorPo?.customerPo?.customer?.name || '-' },
    { label: 'Status', value: props.vendorInvoice?.status || 'pending' },
]
</script>

<template>
    <PrintDocument
        :company="vendorInvoice?.vendorPo?.company"
        title="Vendor Invoice"
        subtitle="Invoice / Tagihan dari Vendor"
        :docNumber="vendorInvoice?.invoice_number || '-'"
        :docDate="vendorInvoice?.invoice_date"
        :status="vendorInvoice?.status || 'pending'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, total }"
        :notes="vendorInvoice?.notes"
        :signatures="['Manajer Keuangan', 'Staff Akuntansi', 'Vendor']"
        :signLabels="['Disetujui Pembayaran,', 'Dicek & Dicatat,', 'Pengirim Invoice,']"
    />
</template>