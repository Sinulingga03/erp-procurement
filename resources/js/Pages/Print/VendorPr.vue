<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ vendorPr: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.vendorPr?.items || []).map((pi, i) => ({
    no: i + 1,
    description: (pi.item?.name || pi.item?.code || '-') + (pi.specs ? ` (${pi.specs})` : ''),
    unit: pi.item?.unit?.code || '-',
    qty: pi.quantity ?? 0,
    price: 0,
    total: 0,
}))

const metaLeft = [
    { label: 'Customer PO Ref', value: props.vendorPr?.customerPo?.po_number || '-' },
    { label: 'Customer', value: props.vendorPr?.customerPo?.customer?.name || '-' },
    { label: 'Tanggal PR', value: formatDate(props.vendorPr?.pr_date) },
]
const metaRight = [
    { label: 'Diminta Oleh', value: props.vendorPr?.requestedBy?.name || '-' },
    { label: 'Vessel', value: props.vendorPr?.customerPo?.vessel?.name || '-' },
    { label: 'Status', value: props.vendorPr?.status || 'draft' },
]
</script>

<template>
    <PrintDocument
        title="Purchase Requisition (Vendor PR)"
        subtitle="Permintaan Pengadaan Barang / Jasa ke Vendor"
        :docNumber="vendorPr?.pr_number || '-'"
        :docDate="vendorPr?.pr_date"
        :status="vendorPr?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ total: 0 }"
        :notes="vendorPr?.notes"
        :signatures="['Manajer Procurement', 'Pembuat PR', 'Bagian Gudang']"
        :signLabels="['Disetujui Oleh,', 'Diminta Oleh,', 'Diverifikasi,']"
    />
</template>