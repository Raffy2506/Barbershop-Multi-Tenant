<script lang="ts">
    let { value }: {
        value: string;
    } = $props();
    const labels: Record<string, string> = { pending: 'Menunggu', confirmed: 'Dikonfirmasi', checked_in: 'Hadir', in_progress: 'Diproses', completed: 'Selesai', cancelled: 'Dibatalkan', expired: 'Kedaluwarsa', no_show: 'Tidak hadir', active: 'Aktif', suspended: 'Nonaktif', at_venue: 'Bayar di tempat' };
</script>
<span class="cl-status" class:ok={['completed','active'].includes(value)} class:wait={value==='pending'} class:bad={['cancelled','expired','suspended','no_show'].includes(value)}>{labels[value] || value}</span>
