<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ goodsReceipt: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.goodsReceipt?.items || []).map((gi, i) => ({
    no: i + 1,
    description: gi.item?.name || gi.vendorPoItem?.item?.name || '-',
    unit: gi.item?.unit?.code || gi.vendorPoItem?.item?.unit?.code || '-',
    qty: gi.quantity_received ?? 0,
    price: gi.vendorPoItem?.unit_price ?? 0,
    total: Number(gi.quantity_received || 0) * Number(gi.vendorPoItem?.unit_price || 0),
}))

const subtotal = items.reduce((s, i) => s + i.total, 0)

const metaLeft = [
    { label: 'Vendor', value: props.goodsReceipt?.vendorPo?.vendor?.name || '-', bold: true },
    { label: 'PO Vendor', value: props.goodsReceipt?.vendorPo?.po_number || '-' },
    { label: 'Tgl Terima', value: formatDate(props.goodsReceipt?.receipt_date) },
]
const metaRight = [
    { label: 'Diterima Oleh', value: props.goodsReceipt?.receivedBy?.name || '-' },
    { label: 'Surat Jalan', value: props.goodsReceipt?.vendor_delivery_note_number || '-' },
    { label: 'Customer Ref', value: props.goodsReceipt?.vendorPo?.customerPo?.customer?.name || '-' },
]

const conditions = (props.goodsReceipt?.items || []).map(gi => gi.condition).filter(Boolean)
const uniqueConditions = [...new Set(conditions)]
if (uniqueConditions.length) {
    metaRight.push({ label: 'Kondisi Barang', value: uniqueConditions.join(', ') })
}
</script>

<template>
    <PrintDocument
        :company="goodsReceipt?.vendorPo?.company"
        title="Goods Receipt"
        subtitle="Bukti Penerimaan Barang"
        :docNumber="goodsReceipt?.receipt_number || '-'"
        :docDate="goodsReceipt?.receipt_date"
        :status="'received'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, total: subtotal }"
        :notes="goodsReceipt?.notes"
        :signatures="['Manajer Gudang', 'Petugas Penerima', 'Vendor / Pengirim']"
        :signLabels="['Mengetahui,', 'Diterima Oleh,', 'Diserahkan Oleh,']"
        footerNote="Dokumen ini merupakan bukti penerimaan barang yang sah dan telah diverifikasi oleh bagian gudang."
    />
</template>