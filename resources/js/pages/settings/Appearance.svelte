<script lang="ts">
    import AppHead from '@/components/AppHead.svelte';
    import AppearanceTabs from '@/components/AppearanceTabs.svelte';
</script>
<AppHead title="Tampilan akun" />
<section class="cl-setting-panel" aria-labelledby="appearance-heading">
    <div class="cl-setting-panel-head"><h2 id="appearance-heading">Preferensi tampilan</h2><p>Pilih tema untuk seluruh antarmuka Cutlane.</p></div>
    <div class="cl-setting-panel-body"><AppearanceTabs/><p class="cl-setting-appearance-note">Tema diterapkan langsung pada homepage, dashboard, reservasi, pembayaran, dan pengaturan akun. Preferensi disimpan di browser ini. Pilihan Sistem mengikuti tema perangkat secara otomatis.</p></div>
</section>
