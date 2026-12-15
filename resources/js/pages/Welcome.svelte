<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import PublicNav from '@/cutlane/components/PublicNav.svelte';
    import Footer from '@/cutlane/components/Footer.svelte';
    import Gallery from '@/cutlane/components/Gallery.svelte';
    import Feedback from '@/cutlane/components/Feedback.svelte';
    import EditorialPhoto from '@/cutlane/components/EditorialPhoto.svelte';
    import { api, errorText, tenantApi } from '@/cutlane/api';
    import type { Page, Tenant, Catalog } from '@/cutlane/types';
    let tenants = $state<Tenant[]>([]), details = $state<Record<string,Catalog>>({}), busy = $state(true), error = $state(''), search = $state(''), location = $state('');
    const services = [{name:'Haircut', description:'Potong rambut sesuai gaya pilihanmu.'},{name:'Beard trim',description:'Rapikan dan bentuk jenggot.'},{name:'Hair wash',description:'Bersihkan rambut sebelum atau setelah potong.'},{name:'Styling',description:'Sentuhan akhir untuk tampilanmu.'}];
    async function load() {
        busy = true; error = '';
        try {
            tenants = (await api<Page<Tenant>>('/backend/tenants')).data.slice(0, 6);
            const found = await Promise.all(tenants.map(async t => { try { return [t.slug, await api<Catalog>(tenantApi(t.slug)+'/catalog')] as const; } catch { return null; } }));
            details = Object.fromEntries(found.filter((v): v is readonly [string,Catalog] => v!==null));
        } catch (e) { error = errorText(e); } finally { busy = false; }
    }
    onMount(() => { void load(); });
</script>
<svelte:head><title>Cutlane | Temukan barbershop</title></svelte:head>
<div class="cl cl-public"><PublicNav/><main id="main">
    <section class="cl-hero" id="home"><h1><span><b>Temukan barbershop</b></span><span><b>yang cocok buatmu.</b></span></h1><p>Bandingkan layanan, pilih kapster, dan pesan jadwal di berbagai barbershop dalam satu tempat.</p>
        <form class="cl-search cl-hero-search" onsubmit={(e)=>{e.preventDefault();router.get('/barbershops',{q:search,location});}}>
            <label class="cl-search-field"><span>Nama barbershop</span><input bind:value={search} placeholder="Cari barbershop"/></label>
            <label class="cl-search-field"><span>Lokasi</span><input bind:value={location} placeholder="Kota atau alamat"/></label>
            <button class="cl-btn" type="submit">Cari barbershop <span aria-hidden="true">↗</span></button>
        </form><a class="cl-hero-browse" href="#catalog">Jelajahi semua barbershop <span aria-hidden="true">↓</span></a>
    </section>
    <div class="cl-home-panorama"><EditorialPhoto src="https://images.unsplash.com/photo-1503951914875-452162b0f3f1?auto=format&fit=crop&w=2000&q=85" alt="Ilustrasi suasana barbershop" caption="Foto ilustrasi · Unsplash"/></div>
    {#if tenants.length}<Gallery {tenants} {details}/>{:else}<section id="catalog" class="cl-wrap cl-section"><h2>Temukan barbershop.</h2><Feedback {busy} {error} retry={load} empty={!busy&&!error}/><Link href="/barbershops" class="cl-textlink">Lihat katalog ↗</Link></section>{/if}
    <section class="cl-wrap cl-section cl-editorial-reservation"><div class="cl-editorial-copy"><h2>Gaya yang pas.<br>Waktu yang kamu pilih.</h2><p>Temukan barbershop yang sesuai dengan kebutuhanmu, lalu atur kunjungan tanpa perlu menebak jadwal.</p><Link href="/barbershops" class="cl-btn">Temukan jadwalmu ↗</Link></div><div class="cl-editorial-visual"><EditorialPhoto src="https://images.unsplash.com/photo-1653875700329-a7c8aca94c95?auto=format&fit=crop&w=1400&q=85" alt="Ilustrasi layanan potong rambut"/><div class="cl-example-ticket"><span class="cl-muted">Contoh reservasi</span><h3>10:30 <small>WIB</small></h3><div class="cl-row"><strong>Classic haircut</strong><small>30 menit</small></div><small class="cl-muted">Ilustrasi tiket, bukan jadwal aktual.</small></div></div></section>
    <section class="cl-wrap cl-section cl-how" id="how"><div class="cl-how-intro"><h2>Pesan.<br>Datang.<br>Jadi rapi.</h2><p>Tiga langkah untuk mengatur waktu potong rambut tanpa perlu menebak-nebak jadwal.</p><Link href="/barbershops" class="cl-textlink">Mulai cari tempat ↗</Link></div><div>{#each [{title:'Temukan tempat.',text:'Bandingkan barbershop, layanan, harga, dan kapster.'},{title:'Atur waktu.',text:'Pilih layanan, kapster, tanggal dan slot waktu yang sesuai.'},{title:'Konfirmasi reservasi.',text:'Tinjau pesanan dan pantau status reservasi.'}] as step,i}<article class="cl-how-step"><span class="cl-mono">0{i+1}</span><div><h3>{step.title}</h3><p>{step.text}</p></div></article>{/each}</div></section>
    <section class="cl-service-section" id="services"><div class="cl-wrap cl-section cl-service-layout"><EditorialPhoto src="https://images.unsplash.com/photo-1558668289-33134711b827?auto=format&fit=crop&w=1200&q=85" alt="Ilustrasi layanan kapster"/><div><h2>Detail kecil.<br>Bedanya besar.</h2>{#each services as service,i}<Link class="cl-service-row" href={'/barbershops?service='+encodeURIComponent(service.name)}><span class="cl-mono">0{i+1}</span><div><h3>{service.name}</h3><p>{service.description}</p></div><span aria-hidden="true">↗</span></Link>{/each}</div></div></section>
    <section class="cl-closing"><div class="cl-wrap"><div><h2>Siap tampil<br><span>lebih rapi?</span></h2><p>Temukan tempat potong rambut dan atur jadwal sesuai waktumu.</p></div><Link href="/barbershops" class="cl-btn">Cari barbershop ↗</Link></div></section>
</main><Footer/></div>
