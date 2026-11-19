<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ vendorPo: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.vendorPo?.items || []).map((pi, i) => ({
    no: i + 1,
    description: pi.item?.name || pi.item?.code || '-',
    unit: pi.item?.unit?.code || '-',
    qty: pi.quantity ?? 0,
    price: pi.unit_price ?? 0,
    total: pi.total_price ?? (Number(pi.quantity || 0) * Number(pi.unit_price || 0)),
}))

const subtotal = items.reduce((s, i) => s + i.total, 0)
const total = Number(props.vendorPo?.total_amount || subtotal)

const metaLeft = [
    { label: 'Vendor', value: props.vendorPo?.vendor?.name || '-', bold: true },
    { label: 'Alamat Vendor', value: props.vendorPo?.vendor?.address || '-' },
    { label: 'Tanggal PO', value: formatDate(props.vendorPo?.po_date) },
    { label: 'TOP', value: (props.vendorPo?.top_days ?? 0) + ' hari' },
]
const metaRight = [
    { label: 'Untuk Customer', value: props.vendorPo?.customerPo?.customer?.name || '-' },
    { label: 'Vessel', value: props.vendorPo?.customerPo?.vessel?.name || '-' },
    { label: 'Customer PO', value: props.vendorPo?.customerPo?.po_number || '-' },
    { label: 'Status', value: props.vendorPo?.status || 'draft' },
]

const references = []
if (props.vendorPo?.customerPo?.po_number) references.push({ label: 'Customer PO', value: props.vendorPo.customerPo.po_number })
if (props.vendorPo?.vendorQuotation?.quotation_number) references.push({ label: 'Vendor Quotation', value: props.vendorPo.vendorQuotation.quotation_number })
</script>

<template>
    <PrintDocument
        :company="vendorPo?.company"
        title="Purchase Order"
        subtitle="Pesanan Pembelian kepada Vendor"
        :docNumber="vendorPo?.po_number || '-'"
        :docDate="vendorPo?.po_date"
        :status="vendorPo?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, total }"
        :notes="vendorPo?.notes"
        :references="references"
        :signatures="['Direktur / Manajer Keuangan', 'Manajer Procurement', 'Vendor / Supplier']"
        :signLabels="['Mengetahui,', 'Dibuat Oleh,', 'Diterima Oleh,']"
    />
</template>