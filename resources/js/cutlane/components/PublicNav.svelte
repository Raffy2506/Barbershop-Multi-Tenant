<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import Brand from './Brand.svelte';
    let menu = $state(''), hidden = $state(false), mobile = $state(false), catalogActive = $state(false);
    let header: HTMLElement;
    let user = $derived(page.props.auth?.user);
    let home = $derived(page.url.split('?')[0] === '/');
    const services = ['Haircut','Beard trim','Hair wash','Styling'];
    function close() { menu = ''; mobile = false; }
    onMount(() => {
        let last = window.scrollY, frame = 0;
        const sync = () => {
            frame = 0; const y = window.scrollY;
            const gallery = document.querySelector('.cl-gallery.pinned');
            const r = gallery?.getBoundingClientRect();
            const active = !!r && r.top <= 1 && r.bottom >= innerHeight - 1;
            if(active) { hidden = true; close(); }
            else if(catalogActive || y < 80) hidden = false;
            else if(!menu && !mobile && Math.abs(y-last)>3) hidden = y>last;
            catalogActive = active; last = y;
        };
        const queue = () => { if (!frame) frame = requestAnimationFrame(sync); };
        const leave = () => { menu = ''; };
        header.addEventListener('mouseleave',leave);
        window.addEventListener('scroll', queue, {passive:true}); window.addEventListener('resize',queue); queue();
        return () => {header.removeEventListener('mouseleave',leave);window.removeEventListener('scroll',queue); window.removeEventListener('resize',queue); cancelAnimationFrame(frame);};
    });
</script>
<svelte:window onkeydown={(e)=>{if(e.key==='Escape')close();}}/>
<header class="cl-public-nav" class:hide={hidden&&!menu&&!mobile} class:catalog-hide={catalogActive} inert={catalogActive} bind:this={header} onfocusout={(e)=>{if(e.relatedTarget instanceof Node&&!header.contains(e.relatedTarget))close();}}>
    <div class="cl-nav-inner"><Brand/><nav class="cl-desktop-nav" aria-label="Navigasi utama"><Link href="/" aria-current={home?'page':undefined} onmouseenter={()=>menu=''}>Beranda</Link><button aria-expanded={menu==='shops'} aria-controls="cl-mega" onmouseenter={()=>menu='shops'} onclick={()=>menu='shops'}>Barbershop <span aria-hidden="true">⌄</span></button><button aria-expanded={menu==='services'} aria-controls="cl-mega" onmouseenter={()=>menu='services'} onclick={()=>menu='services'}>Layanan <span aria-hidden="true">⌄</span></button><a href="/#how" onmouseenter={()=>menu=''}>Cara kerja</a></nav><div class="cl-nav-right"><Link class="cl-nav-login" href={user?'/dashboard':'/login'}>{user?'Workspace':'Masuk'}</Link><Link class="cl-btn cl-nav-cta" href="/barbershops">Cari jadwal ↗</Link><button class="cl-btn secondary cl-mobile-toggle" aria-expanded={mobile} onclick={()=>{menu='';mobile=!mobile;}}>Menu</button></div></div>
    {#if menu}<section id="cl-mega" class="cl-mega" aria-label={menu==='shops'?'Menu barbershop':'Menu layanan'}><div class="cl-mega-intro"><h2>{menu==='shops'?'Temukan tempatmu.':'Potongan yang pas.'}</h2><p>{menu==='shops'?'Jelajahi barbershop independen dan temukan jadwal yang sesuai.':'Pilih layanan yang kamu butuhkan sebelum datang.'}</p><Link href="/barbershops" class="cl-textlink" onclick={close}>Lihat semua barbershop ↗</Link></div><div class="cl-mega-links">{#if menu==='shops'}<Link href="/barbershops" onclick={close}>Semua barbershop <span>↗</span></Link><Link href="/barbershops?location=Banyuwangi" onclick={close}>Banyuwangi <span>↗</span></Link><Link href="/barbershops?location=Jember" onclick={close}>Jember <span>↗</span></Link><Link href={user?(user.platform_role==='admin'?'/admin':'/customer/reservations'):'/login'} onclick={close}>Reservasi saya <span>↗</span></Link>{:else}{#each services as service}<Link href={'/barbershops?service='+encodeURIComponent(service)} onclick={close}>{service}<span>↗</span></Link>{/each}{/if}</div><div class="cl-mega-feature"><span class="cl-brand">cutlane<span>.</span></span><h3>{menu==='shops'?'Beda tempat. Satu cara booking.':'Gaya baru, waktu pilihanmu.'}</h3><Link href="/barbershops" onclick={close}>Mulai eksplorasi ↗</Link></div></section>{/if}
    {#if mobile}<nav class="cl-mobile-nav" aria-label="Navigasi mobile"><Link href="/" onclick={close}>Beranda</Link><Link href="/barbershops" onclick={close}>Barbershop</Link>{#each services as service}<Link href={'/barbershops?service='+encodeURIComponent(service)} onclick={close}>{service}</Link>{/each}<a href="/#how" onclick={close}>Cara kerja</a><Link href={user?'/dashboard':'/login'} onclick={close}>{user?'Workspace':'Masuk'}</Link></nav>{/if}
</header>
{#if menu||mobile}<button class="cl-scrim" aria-label="Tutup menu" onclick={close}></button>{/if}
