<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ customerPo: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const company = props.customerPo?.quotation?.company

const items = (props.customerPo?.items || []).map((pi, i) => ({
    no: i + 1,
    description: pi.item?.name || pi.item?.code || '-',
    unit: pi.item?.unit?.code || '-',
    qty: pi.quantity ?? 0,
    price: pi.unit_price ?? 0,
    total: pi.total_price ?? (Number(pi.quantity || 0) * Number(pi.unit_price || 0)),
}))

const subtotal = items.reduce((s, i) => s + i.total, 0)
const total = Number(props.customerPo?.total_amount || subtotal)

const metaLeft = [
    { label: 'Customer', value: props.customerPo?.customer?.name || '-', bold: true },
    { label: 'Tanggal PO', value: formatDate(props.customerPo?.po_date) },
    { label: 'Due Date Kirim', value: formatDate(props.customerPo?.delivery_due_date) },
]
const metaRight = [
    { label: 'Kapal / Vessel', value: props.customerPo?.vessel?.name || '-' },
    { label: 'Quotation Ref', value: props.customerPo?.quotation?.quotation_number || '-' },
    { label: 'Status', value: props.customerPo?.status || 'draft' },
]

const references = []
if (props.customerPo?.quotation?.quotation_number) {
    references.push({ label: 'Quotation Ref', value: props.customerPo.quotation.quotation_number })
}
</script>

<template>
    <PrintDocument
        :company="company"
        title="Purchase Order Customer"
        subtitle="Pesanan Pembelian Customer"
        :docNumber="customerPo?.po_number || '-'"
        :docDate="customerPo?.po_date"
        :status="customerPo?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, total }"
        :notes="customerPo?.notes"
        :references="references"
        :signatures="['Customer Representative', 'Disetujui Procurement', 'Penerima']"
        :signLabels="['Dipesan Oleh,', 'Dikonfirmasi,', 'Bag. Logistik,']"
    />
</template>