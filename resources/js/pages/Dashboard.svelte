<script lang="ts">
    import { onMount } from 'svelte';
    import { Link, router } from '@inertiajs/svelte';
    import { api, errorText } from '@/cutlane/api';
    import { urls } from '@/cutlane/urls';
    import type { Me } from '@/cutlane/types';
    import Brand from '@/cutlane/components/Brand.svelte';
    let error = $state('');
    onMount(() => { void (async () => { try {
        const me = await api<Me>('/backend/me');
        const m = me.memberships.data;
        const target = me.user.platform_role === 'admin' ? '/admin' : me.memberships.total === 1 && m.length === 1 ? urls.area(m[0].role, 'overview', m[0].slug) : me.memberships.total === 0 ? '/customer' : '/workspace';
        router.visit(target, { replace: true });
    }
    catch (e) {
        error = errorText(e);
    } })(); });
</script>
<svelte:head><title>Workspace | Cutlane</title></svelte:head>
<div class="cl"><div class="cl-wrap cl-section"><Brand/><div style="margin-top:40px"><h1>Workspace Cutlane.</h1><p style="margin-top:12px" role="status">{error||'Menyiapkan workspace sesuai hak aksesmu…'}</p><Link class="cl-btn" style="margin-top:24px" href="/workspace">Pilih workspace →</Link></div></div></div>
