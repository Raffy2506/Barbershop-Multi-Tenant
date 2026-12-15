<script lang="ts">
    import { onMount } from 'svelte';
    import { Link, page } from '@inertiajs/svelte';
    import PublicNav from '@/cutlane/components/PublicNav.svelte';
    import Footer from '@/cutlane/components/Footer.svelte';
    import Feedback from '@/cutlane/components/Feedback.svelte';
    import Pager from '@/cutlane/components/Pager.svelte';
    import TenantArt from '@/cutlane/components/TenantArt.svelte';
    import { api, errorText, money, tenantApi } from '@/cutlane/api';
    import { urls } from '@/cutlane/urls';
    import type { Catalog } from '@/cutlane/types';
    let { slug }: {
        slug: string;
    } = $props();
    let data = $state<Catalog | null>(null), busy = $state(true), error = $state('');
    let pages = $state({ branches_page: 1, services_page: 1, barbers_page: 1 });
    async function load() { busy = true; error = ''; try {
        data = await api<Catalog>(tenantApi(slug) + '/catalog?' + new URLSearchParams(Object.entries(pages).map(([k, v]) => [k, String(v)])));
    }
    catch (e) {
        error = errorText(e);
    }
    finally {
        busy = false;
    } }
    onMount(() => { void load(); });
</script>
<svelte:head><title>{data?.tenant.name||'Barbershop'} | Cutlane</title></svelte:head>
<div class="cl"><PublicNav/><main class="cl-wrap cl-section"><Link class="cl-textlink" href="/barbershops">← Semua barbershop</Link><Feedback {busy} {error} retry={load}/>{#if data&&!busy&&!error}<div class="cl-head" style="margin-top:28px"><div><h1>{data.tenant.name}</h1><p>Informasi cabang, layanan aktif, dan tim kapster.</p></div>{#if page.props.auth?.user?.platform_role!=='admin'}<Link class="cl-btn" href={page.props.auth?.user?urls.book(slug):'/login'}>Pesan jadwal ↗</Link>{/if}</div><div class="cl-grid"><TenantArt name={data.tenant.name}/><section class="cl-panel"><div class="cl-panel-head"><h2>Cabang</h2></div><div class="cl-panel-body">{#each data.branches.data as b (b.id)}<div class="cl-row"><div><strong>{b.name}</strong><small>{b.address||'Alamat belum tersedia'}</small><small>{b.timezone}</small></div></div>{:else}<p class="cl-muted">Belum ada cabang aktif.</p>{/each}</div><Pager current={data.branches.current_page} last={data.branches.last_page} change={(n)=>{pages.branches_page=n;void load();}}/></section></div><div class="cl-grid" style="margin-top:24px"><section class="cl-panel"><div class="cl-panel-head"><h2>Layanan</h2></div><div class="cl-panel-body">{#each data.services.data as service (service.id)}<div class="cl-row"><div><strong>{service.name}</strong><small>{service.duration_minutes} menit</small>{#if service.description}<small>{service.description}</small>{/if}</div><strong>{money(service.price_minor)}</strong></div>{:else}<p>Belum ada layanan aktif.</p>{/each}</div><Pager current={data.services.current_page} last={data.services.last_page} change={(n)=>{pages.services_page=n;void load();}}/></section><section class="cl-panel"><div class="cl-panel-head"><h2>Kapster</h2></div><div class="cl-panel-body">{#each data.barbers.data as b (b.id)}<div class="cl-row"><div><strong>{b.display_name}</strong><small>{b.bio||'Kapster'}</small></div></div>{:else}<p>Belum ada kapster aktif.</p>{/each}</div><Pager current={data.barbers.current_page} last={data.barbers.last_page} change={(n)=>{pages.barbers_page=n;void load();}}/></section></div>{/if}</main><Footer/></div>
