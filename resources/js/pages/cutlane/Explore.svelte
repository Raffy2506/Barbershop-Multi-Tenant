<script lang="ts">
    import { untrack } from 'svelte';
    import { page } from '@inertiajs/svelte';
    import PublicNav from '@/cutlane/components/PublicNav.svelte';
    import Footer from '@/cutlane/components/Footer.svelte';
    import ShopCard from '@/cutlane/components/ShopCard.svelte';
    import Pager from '@/cutlane/components/Pager.svelte';
    import Feedback from '@/cutlane/components/Feedback.svelte';
    import { api, errorText, queryPage, tenantApi } from '@/cutlane/api';
    import type { Page, Tenant, Catalog } from '@/cutlane/types';
    let data = $state<Page<Tenant> | null>(null), busy = $state(true), error = $state(''), query = $state(''), location = $state(''), service = $state(''), details = $state<Record<string,Catalog>>({}), applied = $state({query:'',location:'',service:''}), unavailable = $state(0);
    const normalize = (s: string) => s.trim().toLocaleLowerCase('id-ID');
    const aliases: Record<string,string[]> = {haircut:['haircut','potong rambut','hair cut'], 'beard trim':['beard trim','cukur jenggot','jenggot'], 'hair wash':['hair wash','keramas'], styling:['styling','penataan rambut']};
    let items = $derived((data?.data || []).filter(t => {
        if(!normalize(t.name).includes(normalize(applied.query))) return false;
        const d = details[t.slug];
        const loc = normalize(applied.location), svc = normalize(applied.service);
        return (!loc || !!d?.branches.data.some(b=>normalize(b.name+' '+(b.address||'')).includes(loc))) && (!svc || !!d?.services.data.some(s=>(aliases[svc]||[svc]).some(term=>normalize(s.name+' '+(s.description||'')).includes(term))));
    }));
    let sequence = 0;
    async function load(n = 1) {
        const id = ++sequence; busy = true; error = ''; unavailable = 0;
        try {
            const result = await api<Page<Tenant>>(queryPage('/backend/tenants', n));
            if(id!==sequence) return;
            data = result; details = {};
            const candidates = result.data.filter(t=>normalize(t.name).includes(normalize(applied.query)));
            for(let i=0; i<candidates.length; i+=4) {
                const batch = await Promise.all(candidates.slice(i,i+4).map(async t=>{try {return [t.slug,await api<Catalog>(tenantApi(t.slug)+'/catalog')] as const;} catch{return null;}}));
                if(id!==sequence)return;
                for(const item of batch) {if(item)details[item[0]]=item[1]; else unavailable++;}
            }
        } catch(e) {if(id===sequence)error=errorText(e);} finally {if(id===sequence)busy=false;}
    }
    function apply(){applied={query,location,service};void load();}
    function reset(){query='';location='';service='';apply();}
    $effect(()=>{const url = new URL(page.url,'http://cutlane.local'); untrack(()=>{query=url.searchParams.get('q')||'';location=url.searchParams.get('location')||'';service=url.searchParams.get('service')||'';apply();}); return()=>{sequence++;};});
</script>
<svelte:head><title>Jelajahi barbershop | Cutlane</title></svelte:head>
<div class="cl cl-public"><PublicNav/><main class="cl-wrap cl-section cl-explore"><div class="cl-head"><div><h1>Jelajahi barbershop.</h1><p>Temukan tempat dan layanan sesuai kebutuhanmu.</p></div></div><form class="cl-explore-filters" onsubmit={(e)=>{e.preventDefault();apply();}}><label class="cl-field">Nama barbershop<input bind:value={query} placeholder="Cari nama"/></label><label class="cl-field">Lokasi<input bind:value={location} placeholder="Kota atau alamat"/></label><label class="cl-field">Layanan<input bind:value={service} placeholder="Haircut, keramas…"/></label><button class="cl-btn" type="submit" disabled={busy}>Cari ↗</button><button class="cl-btn secondary" type="button" onclick={reset} disabled={busy}>Reset</button></form><Feedback {busy} {error} retry={()=>load()} empty={!items.length}/>{#if !busy&&!error&&data}<div class="cl-results"><span>{items.length} hasil pada halaman ini</span><span class="cl-muted">{data.total} tenant aktif · Filter berdasarkan katalog halaman aktif</span></div>{#if unavailable&&(applied.location||applied.service)}<p class="cl-notice">{unavailable} katalog tidak dapat dimuat; hasil filter mungkin belum lengkap.</p>{/if}<div class="cl-catalog-grid">{#each items as tenant,i (tenant.slug)}<ShopCard {tenant} index={i} detail={details[tenant.slug]}/>{/each}</div><Pager current={data.current_page} last={data.last_page} change={load} {busy}/>{/if}</main><Footer/></div>
