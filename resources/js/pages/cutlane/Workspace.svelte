<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import Brand from '@/cutlane/components/Brand.svelte';
    import Admin from '@/cutlane/features/Admin.svelte';
    import Resources from '@/cutlane/features/Resources.svelte';
    import Staff from '@/cutlane/features/Staff.svelte';
    import Schedules from '@/cutlane/features/Schedules.svelte';
    import Activity from '@/cutlane/features/Activity.svelte';
    import BookingWizard from '@/cutlane/features/BookingWizard.svelte';
    import BookingList from '@/cutlane/features/BookingList.svelte';
    import BookingDetail from '@/cutlane/features/BookingDetail.svelte';
    import WorkspaceSelector from '@/cutlane/features/WorkspaceSelector.svelte';
    import CustomerHome from '@/cutlane/features/CustomerHome.svelte';
    import type { Area, Tenant } from '@/cutlane/types';
    import { urls } from '@/cutlane/urls';
    let { area = 'switcher', section = 'overview', tenant = null, tenantSlug = null, reference = null, barberIds = [], payAtVenue = false, qrisEnabled = false }: {
        area?: Area;
        section?: string;
        tenant?: Tenant | null;
        tenantSlug?: string | null;
        reference?: string | null;
        barberIds?: number[];
        payAtVenue?: boolean;
        qrisEnabled?: boolean;
    } = $props();
    let slug = $derived(tenant?.slug || tenantSlug || '');
    let operational = $derived(['admin', 'partner', 'barber'].includes(area));
    let label = $derived(({ admin: 'Administrator', partner: 'Mitra', barber: 'Kapster', customer: 'Pelanggan', shared: 'Akun', switcher: 'Workspace' })[area]);
    let menus = $derived(area === 'admin' ? [['overview', 'Dashboard'], ['tenants', 'Mitra barbershop'], ['users', 'Pengguna']] : area === 'partner' ? [['overview', 'Dashboard'], ['bookings', 'Reservasi'], ['branches', 'Cabang'], ['services', 'Layanan'], ['barbers', 'Kapster'], ['staff', 'Tim & undangan'], ['schedules', 'Jadwal & keahlian'], ['reports', 'Laporan'], ['audit', 'Audit aktivitas']] : [['overview', 'Dashboard'], ['bookings', 'Reservasi saya'], ['schedules', 'Jam kerja']]);
    let current = $derived(section === 'detail' ? 'bookings' : section);
    const navIcons: Record<string,string> = {
        overview:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
        bookings:'M4 6h16v15H4zM8 3v6m8-6v6M4 11h16m-12 5h4',
        tenants:'M3 10l2-6h14l2 6v3H3zM5 13v8h14v-8m-10 8v-5h6v5',
        branches:'M12 21s7-5 7-12a7 7 0 0 0-14 0c0 7 7 12 7 12zM12 6a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
        services:'M3 4h18v16H3zM7 9h10M7 13h10M7 17h6',
        barbers:'M6 6a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM6 15a3 3 0 1 0 0 6 3 3 0 0 0 0-6zM9 11l12-7M9 16l12 5M12 13l4 2',
        users:'M16 21v-3a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v3M10 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM17 4a4 4 0 0 1 0 7m1 3a4 4 0 0 1 3 4v3',
        staff:'M16 21v-3a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v3M10 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM19 7v6m-3-3h6',
        schedules:'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l4 2',
        reports:'M3 3v18h18M7 16v-4m5 4V8m5 8V5',
        audit:'M5 3h14v18H5zM9 8h6M9 12h6M9 16h4',
    };
    function logout() { router.post('/logout'); }
</script>
<svelte:head><title>{label} | Cutlane</title></svelte:head>
<div class="cl">
{#if operational}<div class="cl-shell"><aside class="cl-sidebar"><Brand/><div class="cl-workspace-name"><span class="cl-workspace-mark" aria-hidden="true">{(tenant?.name||'Cutlane').slice(0,1).toUpperCase()}</span><div><strong>{tenant?.name||'Cutlane Platform'}</strong><small>{label}</small></div></div><nav aria-label="Navigasi workspace">{#each menus as item}<Link href={urls.area(area,item[0],slug)} aria-current={current===item[0]?'page':undefined}><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="square" aria-hidden="true"><path d={navIcons[item[0]]||navIcons.overview}/></svg>{item[1]}</Link>{/each}</nav><div class="cl-side-bottom"><Link href="/workspace">← Ganti workspace</Link><Link href="/settings/profile">Pengaturan akun</Link><button class="cl-btn secondary small" onclick={logout}>Keluar</button></div></aside><main class="cl-main"><header class="cl-topbar"><span class="cl-muted">{label} / {menus.find(m=>m[0]===current)?.[1]||'Detail'}</span><div class="cl-actions"><Link class="cl-textlink" href="/notifications">Notifikasi</Link><strong>{page.props.auth?.user?.name||label}</strong></div></header><div class="cl-work-content cl-animate">{@render content()}</div></main></div>
{:else}<header class="cl-topbar customer"><Brand/><nav class="cl-customer-nav" aria-label="Navigasi pelanggan">{#if page.props.auth?.user?.platform_role!=='admin'}<Link href="/customer" aria-current={area==='customer'&&section==='overview'?'page':undefined}>Beranda</Link><Link href="/barbershops">Eksplorasi</Link><Link href="/customer/reservations" aria-current={area==='customer'&&section==='reservations'?'page':undefined}>Reservasi saya</Link>{/if}{#if area!=='customer'}<Link href="/workspace" aria-current={area==='switcher'?'page':undefined}>Workspace</Link>{/if}<Link href="/notifications" aria-current={section==='notifications'?'page':undefined}>Notifikasi</Link></nav><div class="cl-actions"><Link href="/settings/profile" class="cl-textlink">Akun</Link><button class="cl-btn secondary small" onclick={logout}>Keluar</button></div></header><main class="cl-wrap cl-customer-content cl-animate">{@render content()}</main>{/if}
</div>
{#snippet content()}
    {#key `${area}/${slug}/${section}/${reference}`}
    {#if area==='switcher'}<WorkspaceSelector/>
    {:else if area==='shared'}<Activity {area} {section}/>
    {:else if area==='admin'}<Admin {section}/>
    {:else if section==='booking'}<BookingWizard {slug} {payAtVenue} {qrisEnabled}/>
    {:else if section==='detail'&&reference}<BookingDetail {area} {slug} {reference} {payAtVenue} {qrisEnabled} {barberIds}/>
    {:else if area==='customer'&&section==='overview'}<CustomerHome/>
    {:else if ['reservations','bookings'].includes(section)}<BookingList {area} {slug} {barberIds}/>
    {:else if section==='overview'}<div class="cl-head"><div><h1>{area==='partner'?'Ringkasan operasional.':'Agenda kerja.'}</h1><p>{tenant?.name} · {area==='partner'?'Pantau aktivitas bisnis dan reservasi.':'Reservasi yang ditugaskan ke profilmu.'}</p></div><Link class="cl-btn" href={urls.area(area,'schedules',slug)}>Lihat jadwal ↗</Link></div><BookingList {area} {slug} {barberIds} overview/>
    {:else if section==='branches'||section==='services'||section==='barbers'}<Resources {slug} kind={section}/>
    {:else if section==='staff'}<Staff {slug}/>
    {:else if section==='schedules'}<Schedules {slug} {barberIds} manager={area==='partner'}/>
    {:else if section==='reports'||section==='audit'}<Activity {area} {section} {slug}/>
    {/if}
    {/key}
{/snippet}
