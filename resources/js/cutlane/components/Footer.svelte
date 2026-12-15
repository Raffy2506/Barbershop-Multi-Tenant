<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import Brand from './Brand.svelte';
</script>
<footer class="cl-footer"><div class="cl-wrap"><div class="cl-footer-grid"><div><Brand/><p>Cutlane menghubungkan pelanggan dengan berbagai barbershop independen. Temukan tempat dan atur jadwal dalam satu platform.</p></div><div><strong>Eksplorasi</strong><Link href="/barbershops">Barbershop</Link><a href="/#services">Layanan</a><a href="/#how">Cara kerja</a></div><div><strong>Akun</strong><Link href="/dashboard">Workspace</Link><Link href="/login">Masuk</Link><Link href="/register">Daftar</Link></div></div><div class="cl-row cl-footer-bottom"><span>© {new Date().getFullYear()} Cutlane</span><a href="/#home">Kembali ke atas ↑</a></div></div></footer>
