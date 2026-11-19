<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ customerInvoice: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.customerInvoice?.items || []).map((ci, i) => ({
    no: i + 1,
    description: ci.item?.name || ci.item?.code || '-',
    unit: ci.item?.unit?.code || '-',
    qty: ci.quantity ?? 0,
    price: ci.unit_price ?? 0,
    total: ci.total_price ?? (Number(ci.quantity || 0) * Number(ci.unit_price || 0)),
}))

const subtotal = Number(props.customerInvoice?.subtotal || items.reduce((s, i) => s + i.total, 0))
const taxRate = Number(props.customerInvoice?.tax_rate ?? 11)
const taxAmount = Number(props.customerInvoice?.tax_amount ?? (subtotal * taxRate / 100))
const total = Number(props.customerInvoice?.total_amount || (subtotal + taxAmount))

const metaLeft = [
    { label: 'Customer', value: props.customerInvoice?.customer?.name || '-', bold: true },
    { label: 'Alamat Customer', value: props.customerInvoice?.customer?.address || '-' },
    { label: 'NPWP Customer', value: props.customerInvoice?.customer?.npwp || '-' },
    { label: 'Tanggal Invoice', value: formatDate(props.customerInvoice?.invoice_date) },
]
const metaRight = [
    { label: 'Jatuh Tempo', value: formatDate(props.customerInvoice?.due_date), bold: true },
    { label: 'Delivery Order', value: props.customerInvoice?.deliveryOrder?.do_number || '-' },
    { label: 'Kapal / Vessel', value: props.customerInvoice?.deliveryOrder?.vessel?.name || '-' },
    { label: 'Status', value: props.customerInvoice?.status || 'draft' },
]

const references = []
if (props.customerInvoice?.deliveryOrder?.do_number) references.push({ label: 'Delivery Order', value: props.customerInvoice.deliveryOrder.do_number })
</script>

<template>
    <PrintDocument
        :company="customerInvoice?.company"
        title="Faktur Penjualan"
        subtitle="Customer Commercial Invoice"
        :docNumber="customerInvoice?.invoice_number || '-'"
        :docDate="customerInvoice?.invoice_date"
        :status="customerInvoice?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, taxRate, taxAmount, total }"
        :notes="customerInvoice?.notes"
        :references="references"
        :signatures="['Direktur Keuangan', 'Finance & Tax Department', 'Customer Akseptasi']"
        :signLabels="['Menyetujui,', 'Diterbitkan Oleh,', 'Diterima Oleh,']"
        footerNote="Pembayaran ditransfer ke rekening resmi perusahaan. Mohon cantumkan nomor invoice pada berita transfer."
    />
</template>