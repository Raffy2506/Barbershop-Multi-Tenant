<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import TenantArt from './TenantArt.svelte';
    import type { Tenant, Catalog } from '../types';
    import { urls } from '../urls';
    import { money } from '../api';
    let { tenant, index = 0, detail }: { tenant: Tenant; index?: number; detail?: Catalog } = $props();
    let price = $derived(detail?.services.data.length && detail.services.last_page===1 ? Math.min(...detail.services.data.map(s=>s.price_minor)) : null);
</script>
<article class="cl-shopcard"><Link class="cl-shop-art-link" href={urls.shop(tenant.slug)} aria-label={'Lihat '+tenant.name}><TenantArt name={tenant.name} {index}/></Link><p class="cl-shop-location">{detail?.branches.data[0]?.name||'Barbershop independen'}</p><h3><Link href={urls.shop(tenant.slug)}>{tenant.name}</Link></h3><p class="cl-muted">{detail?.services.data.slice(0,3).map(s=>s.name).join(' · ')||'Lihat cabang, layanan dan kapster.'}</p><div class="cl-row"><strong>{price!==null?'Mulai '+money(price):'Lihat layanan'}</strong><Link class="cl-btn secondary small" href={urls.shop(tenant.slug)}>Detail ↗</Link></div></article>
