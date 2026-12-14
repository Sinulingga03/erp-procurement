<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({
    request: Object,
    company: { type: Object, default: null },
})

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.request?.items || []).map((ri, i) => ({
    no: ri.line_no ? ri.line_no + (ri.sub_line ? '.' + ri.sub_line : '') : i + 1,
    description: ri.item?.name || ri.item?.code || '-',
    unit: ri.item?.unit?.code || '-',
    qty: ri.quantity ?? 0,
    price: 0,
    total: 0,
}))

const metaLeft = [
    { label: 'Customer', value: props.request?.customer?.name || '-' },
    { label: 'Tanggal Request', value: formatDate(props.request?.request_date) },
    { label: 'PIC', value: props.request?.pic?.name || '-' },
]
const metaRight = [
    { label: 'Kapal / Vessel', value: props.request?.vessel?.name || '-' },
    { label: 'Status', value: props.request?.status || 'draft' },
]
</script>

<template>
    <PrintDocument
        :company="company"
        title="Request Order"
        subtitle="Permintaan Pengadaan Barang / Jasa"
        :docNumber="request?.request_number || '-'"
        :docDate="request?.request_date"
        :status="request?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ total: 0 }"
        :notes="request?.notes"
        :signatures="['Direktur / Manajer Keuangan', 'PIC Procurement', 'Penerima']"
        :signLabels="['Mengetahui,', 'Dibuat Oleh,', 'Diterima Oleh,']"
    />
</template>