<script setup>
import PrintDocument from '@/Components/Print/PrintDocument.vue'

const props = defineProps({ deliveryOrder: Object })

const formatDate = (date) => date ? new Date(date).toLocaleDateString('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }) : '-'

const items = (props.deliveryOrder?.items || []).map((di, i) => ({
    no: i + 1,
    description: di.item?.name || di.item?.code || '-',
    unit: di.item?.unit?.code || '-',
    qty: di.quantity ?? 0,
    price: di.customerPoItem?.unit_price ?? 0,
    total: Number(di.quantity || 0) * Number(di.customerPoItem?.unit_price || 0),
}))

const subtotal = items.reduce((s, i) => s + i.total, 0)

const metaLeft = [
    { label: 'Customer', value: props.deliveryOrder?.customer?.name || '-', bold: true },
    { label: 'Alamat Tujuan', value: props.deliveryOrder?.customer?.address || '-' },
    { label: 'Tgl Kirim', value: formatDate(props.deliveryOrder?.do_date) },
]
const metaRight = [
    { label: 'Vessel', value: props.deliveryOrder?.vessel?.name || '-' },
    { label: 'Customer PO', value: props.deliveryOrder?.customerPo?.po_number || '-' },
    { label: 'Driver', value: props.deliveryOrder?.driver_name || '-' },
    { label: 'Status', value: props.deliveryOrder?.status || 'draft' },
]

if (props.deliveryOrder?.driver_phone) {
    metaRight.push({ label: 'Telp Driver', value: props.deliveryOrder.driver_phone })
}
if (props.deliveryOrder?.recipient_name) {
    metaRight.push({ label: 'Penerima', value: props.deliveryOrder.recipient_name })
}
if (props.deliveryOrder?.prepared_by_name) {
    metaRight.push({ label: 'Disiapkan Oleh', value: props.deliveryOrder.prepared_by_name })
}

const references = []
if (props.deliveryOrder?.customerPo?.po_number) references.push({ label: 'Customer PO', value: props.deliveryOrder.customerPo.po_number })
</script>

<template>
    <PrintDocument
        :company="deliveryOrder?.company"
        title="Delivery Order"
        subtitle="Surat Perintah Pengiriman / Pengiriman Barang"
        :docNumber="deliveryOrder?.do_number || '-'"
        :docDate="deliveryOrder?.do_date"
        :status="deliveryOrder?.status || 'draft'"
        :metaLeft="metaLeft"
        :metaRight="metaRight"
        :items="items"
        :totals="{ subtotal, total: subtotal }"
        :notes="deliveryOrder?.notes"
        :references="references"
        :signatures="['Manajer Operasional', 'Petugas Pengiriman', 'Penerima / Customer']"
        :signLabels="['Mengetahui,', 'Dikirim Oleh,', 'Diterima Oleh,']"
        footerNote="Dokumen ini sah sebagai bukti pengiriman. Harap ditandatangani oleh penerima sebagai bukti serah terima."
    />
</template>