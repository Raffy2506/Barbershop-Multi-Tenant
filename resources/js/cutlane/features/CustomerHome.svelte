<script lang="ts">
    import { onMount } from 'svelte';
    import { Link, page, router } from '@inertiajs/svelte';
    import { api, errorText, dateTime, money, instant, tenantApi } from '../api';
    import { urls } from '../urls';
    import type { Page, Tenant, Booking, Catalog } from '../types';
    import ShopCard from '../components/ShopCard.svelte';
    import Status from '../components/Status.svelte';
    import Feedback from '../components/Feedback.svelte';
    let bookings = $state<Page<Booking> | null>(null), tenants = $state<Tenant[]>([]), error = $state(''), busy = $state(true), rail: HTMLDivElement;
    let details = $state<Record<string,Catalog>>({}), query = $state(''), location = $state('');
    let upcoming = $derived((bookings?.data || []).filter(b => ['pending', 'confirmed', 'checked_in', 'in_progress'].includes(b.status) && instant(b.ends_at) > new Date()).sort((a, b) => instant(a.starts_at).getTime() - instant(b.starts_at).getTime())[0]);
    async function load() { busy = true; error = ''; try {
        const [b, t] = await Promise.all([api<Page<Booking>>('/backend/me/bookings'), api<Page<Tenant>>('/backend/tenants')]);
        bookings = b;
        tenants = t.data.slice(0, 8);
        const entries = await Promise.all(tenants.map(async tenant=>{try{return [tenant.slug,await api<Catalog>(tenantApi(tenant.slug)+'/catalog')] as const;}catch{return null;}}));
        details = Object.fromEntries(entries.filter((v): v is readonly [string,Catalog]=>v!==null));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    function move(dir: number) { rail?.scrollBy({ left: dir * rail.clientWidth * .75, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' }); }
    onMount(() => { void load(); });
</script>
<div class="cl-customer-head cl-head"><div><p class="cl-customer-date">{new Intl.DateTimeFormat('id-ID',{weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(new Date())}</p><h1>Halo, {String(page.props.auth?.user?.name||'pelanggan').split(' ')[0]}.</h1><p>Jadwal dan pilihan barbershop, dalam satu tempat.</p></div><Link class="cl-textlink" href="/settings/profile">Profil saya ↗</Link></div>
<Feedback {busy} {error} retry={load}/>
<div class="cl-customer-hero"><div class="cl-customer-intro"><div><h2>Potongan berikutnya.<br>Waktu pilihanmu.</h2><p>Temukan tempat, pilih kapster, dan atur kunjunganmu.</p></div><form class="cl-customer-search" onsubmit={(e)=>{e.preventDefault();router.get('/barbershops',{q:query,location});}}><label class="cl-field">Barbershop<input bind:value={query} placeholder="Cari nama barbershop"/></label><label class="cl-field">Lokasi<input bind:value={location} placeholder="Kota atau alamat"/></label><button class="cl-btn" type="submit">Cari jadwal ↗</button></form></div>
<div class="cl-ticket cl-customer-ticket"><div class="cl-row"><span>Reservasi mendatang</span>{#if upcoming}<Status value={upcoming.status}/>{/if}</div>{#if upcoming}<div><small class="cl-mono">{upcoming.reference.slice(0,8)}</small><h2>{tenants.find(t=>t.slug===upcoming?.tenant)?.name||upcoming.tenant}</h2><p class="cl-ticket-time">{new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',timeZone:'Asia/Jakarta'}).format(instant(upcoming.starts_at))} <small>WIB</small></p></div><div><div class="cl-row"><span>Jadwal</span><strong>{dateTime(upcoming.starts_at)}</strong></div><div class="cl-row"><span>Nilai reservasi</span><strong>{money(upcoming.total_minor)}</strong></div></div><Link class="cl-btn" href={urls.detail('customer',upcoming.tenant||'',upcoming.reference)}>Lihat tiket ↗</Link>{:else}<div><h2>{busy?'Memuat jadwal…':'Belum ada jadwal.'}</h2><p>{error?'Data belum dapat dimuat.':'Pada halaman riwayat terbaru.'}</p></div><Link class="cl-btn" href="/customer/reservations">Lihat semua reservasi →</Link>{/if}</div></div>
<section class="cl-customer-discover"><div class="cl-head"><div><h2>Temukan tempatmu.</h2><p>Jelajahi barbershop independen.</p></div><div class="cl-actions"><button class="cl-btn secondary" onclick={()=>move(-1)} aria-label="Sebelumnya">←</button><button class="cl-btn secondary" onclick={()=>move(1)} aria-label="Selanjutnya">→</button></div></div><div class="cl-rail" bind:this={rail}>{#each tenants as tenant,i (tenant.slug)}<ShopCard {tenant} index={i} detail={details[tenant.slug]}/>{:else}<p class="cl-muted">Belum ada katalog.</p>{/each}</div><div class="cl-row"><span class="cl-muted">Geser untuk pilihan lainnya</span><Link class="cl-textlink" href="/barbershops">Lihat semua ↗</Link></div></section>
<section class="cl-customer-services"><h2>Layanan pilihanmu.</h2><div class="cl-quick-services">{#each ['Haircut','Beard trim','Hair wash','Styling'] as service}<Link href={'/barbershops?service='+encodeURIComponent(service)}>{service}<span>↗</span></Link>{/each}</div></section>
<div class="cl-head" style="margin-top:42px"><h2>Riwayat reservasi</h2><Link class="cl-textlink" href="/customer/reservations">Semua →</Link></div><section class="cl-panel cl-customer-history"><div class="cl-panel-body">{#each bookings?.data.slice(0,4)||[] as b (b.reference)}<div class="cl-row"><div><strong>{tenants.find(t=>t.slug===b.tenant)?.name||b.tenant}</strong><small>{dateTime(b.starts_at)} WIB · {money(b.total_minor)}</small></div><div class="cl-actions"><Status value={b.status}/><Link class="cl-btn secondary small" href={urls.detail('customer',b.tenant||'',b.reference)}>Detail ↗</Link></div></div>{:else}<p>Belum ada riwayat.</p>{/each}</div></section>
