<script lang="ts">
    import { onMount } from 'svelte';
    import { Link } from '@inertiajs/svelte';
    import { money } from '../api';
    import type { Tenant, Catalog } from '../types';
    import TenantArt from './TenantArt.svelte';
    import { urls } from '../urls';
    let { tenants, details = {} }: {
        tenants: Tenant[];
        details?: Record<string, Catalog>;
    } = $props();
    let section: HTMLElement, track: HTMLDivElement;
    let pinned = $state(false), active = $state(false), position = $state(0), max = $state(0), index = $state(0), height = $state(0);
    let frame = 0;
    function price(slug: string) { const list = details[slug]?.services.data || []; return list.length && details[slug]?.services.last_page === 1 ? Math.min(...list.map(s=>s.price_minor)) : null; }
    const speed = 1.18;
    const start = () => section.getBoundingClientRect().top + window.scrollY;
    function read() { if(!track)return; position = track.scrollLeft; index = Math.min(tenants.length - 1, Math.max(0, Math.round(position / (track.clientWidth + 24)))); }
    function sync() { frame = 0; if (!section || !track)
        return; const delta = window.scrollY - start(); active = pinned && delta >= -1 && delta <= max / speed + 1; if (pinned) {
        track.scrollLeft = Math.max(0, Math.min(max, delta * speed));
    } read(); }
    function queue() { if (!frame)
        frame = requestAnimationFrame(sync); }
    function layout() { if (!track)
        return; height = window.innerHeight; max = Math.max(0, track.scrollWidth - track.clientWidth); pinned = height >= 420 && tenants.length > 1 && max > 4 && !matchMedia('(prefers-reduced-motion: reduce)').matches; queue(); }
    function move(direction: number) { const x = Math.max(0, Math.min(max, position + direction * (track.clientWidth + 24))); if (pinned)
        window.scrollTo({ top: start() + x / speed, behavior: 'smooth' });
    else
        track.scrollTo({ left: x, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' }); }
    onMount(() => { const motion = matchMedia('(prefers-reduced-motion: reduce)'); const observer = new ResizeObserver(layout); observer.observe(track); window.addEventListener('scroll', queue, { passive: true }); window.addEventListener('resize', layout); motion.addEventListener('change', layout); layout(); return () => { observer.disconnect(); window.removeEventListener('scroll', queue); window.removeEventListener('resize', layout); motion.removeEventListener('change', layout); cancelAnimationFrame(frame); }; });
</script>
<section id="catalog" class="cl-gallery" class:pinned class:is-active={active} bind:this={section} style:height={pinned?`${height+max/speed}px`:undefined} style:--gallery-height={`${height}px`}>
    <div class="cl-gallery-stage"><div class="cl-head"><div><h2>Temukan barbershop.</h2><p>Berbagai tempat, satu cara reservasi.</p></div><div class="cl-actions"><button class="cl-btn secondary" aria-label="Sebelumnya" onclick={()=>move(-1)} disabled={position<2}>←</button><button class="cl-btn secondary" aria-label="Berikutnya" onclick={()=>move(1)} disabled={max-position<2}>→</button></div></div>
        <div class="cl-gallery-track" bind:this={track} onscroll={read} onfocusin={(e)=>{if(!pinned||!(e.target instanceof HTMLElement))return;const slide=e.target.closest('.cl-slide');if(!slide)return;const x=slide.getBoundingClientRect().left-track.getBoundingClientRect().left+track.scrollLeft;if(Math.abs(x-position)>4)window.scrollTo({top:start()+x/speed,behavior:'instant'});}} role="group" aria-label="Katalog horizontal">
            {#each tenants as tenant,i (tenant.slug)}<article class="cl-slide"><TenantArt name={tenant.name} index={i}/><div class="cl-slide-content"><span class="cl-slide-location">{details[tenant.slug]?.branches.data[0]?.name||'Barbershop independen'}</span><h3>{tenant.name}</h3><p class="cl-muted">{details[tenant.slug]?.services.data.slice(0,3).map(s=>s.name).join(' · ')||'Lihat layanan dan jadwal yang tersedia.'}</p><div class="cl-slide-book"><div>{#if price(tenant.slug)!==null}<small>Mulai dari</small><strong>{money(price(tenant.slug)??0)}</strong>{:else}<small>Harga dan layanan</small><strong>Lihat katalog</strong>{/if}</div><Link class="cl-btn" href={urls.shop(tenant.slug)}>Lihat detail ↗</Link></div></div></article>{/each}
        </div>
        <div class="cl-gallery-foot"><span>{pinned?'Scroll ke bawah untuk menjelajahi katalog.':'Geser untuk menjelajahi katalog.'}</span><div class="cl-gallery-progress"><span style:width={`${max?position/max*100:100}%`}></span></div><span class="cl-mono">{String(index+1).padStart(2,'0')} / {String(tenants.length).padStart(2,'0')}</span><Link class="cl-textlink" href="/barbershops">Semua →</Link></div>
    </div>
</section>
