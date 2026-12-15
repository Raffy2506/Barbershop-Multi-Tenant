<script lang="ts">
    import { Link, page, router } from '@inertiajs/svelte';
    import type { Snippet } from 'svelte';
    import Brand from '@/cutlane/components/Brand.svelte';
    import { currentUrlState } from '@/lib/currentUrl.svelte';
    import { toUrl } from '@/lib/utils';
    import { edit as editProfile } from '@/routes/profile';
    import { edit as editSecurity } from '@/routes/security';
    import { edit as editAppearance } from '@/routes/appearance';
    let { children }: { children?: Snippet } = $props();
    const url = currentUrlState();
    const user = $derived(page.props.auth.user);
    const isAdmin = $derived(user.platform_role === 'admin');
    const items = [
        { title: 'Profil', subtitle: 'Identitas dan kontak', href: editProfile(), icon: 'M20 21v-2a5 5 0 0 0-5-5H9a5 5 0 0 0-5 5v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z' },
        { title: 'Keamanan', subtitle: 'Kata sandi dan akses', href: editSecurity(), icon: 'M12 3 3 7v5c0 5 9 9 9 9s9-4 9-9V7zM8 12l3 3 5-6' },
        { title: 'Tampilan', subtitle: 'Preferensi visual', href: editAppearance(), icon: 'M3 4h18v12H3zM12 16v4M8 20h8' },
    ];
    const initials = $derived(user.name.trim().split(/\s+/).slice(0,2).map(n=>n[0]).join('').toUpperCase() || 'C');
    const active = $derived(items.find(item=>url.isCurrentUrl(item.href,url.currentUrl))?.title || 'Akun');
</script>
<div class="cl cl-settings">
    <header class="cl-setting-header">
        <Brand />
        <div class="cl-setting-header-right">
            <Link href={isAdmin ? '/admin' : '/dashboard'} class="cl-setting-return" aria-label="Kembali ke dashboard"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 12H4m6-6-6 6 6 6"/></svg><span>Kembali ke dashboard</span></Link>
            <button type="button" class="cl-btn secondary" onclick={()=>router.post('/logout')}>Keluar <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M10 4H4v16h6m4-13 5 5-5 5m5-5H9"/></svg></button>
        </div>
    </header>
    <div class="cl-setting-frame">
        <aside class="cl-setting-sidebar">
            <div class="cl-setting-account">
                <span class="cl-setting-avatar" aria-hidden="true">{initials}</span>
                <div><strong>{user.name}</strong><p>{isAdmin ? 'Administrator platform' : 'Akun Cutlane'}</p></div>
            </div>
            <nav aria-label="Pengaturan akun">
                {#each items as item (item.title)}
                    <Link href={toUrl(item.href)} aria-current={active===item.title?'page':undefined}>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d={item.icon}/></svg>
                        <span><strong>{item.title}</strong><small>{item.subtitle}</small></span>
                        <svg class="cl-setting-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    </Link>
                {/each}
            </nav>
            <div class="cl-setting-sidebar-end"><Link href="/workspace">Ganti workspace <span aria-hidden="true">↗</span></Link><Link href="/">Beranda Cutlane <span aria-hidden="true">↗</span></Link></div>
        </aside>
        <main class="cl-setting-main" id="settings-main">
            <div class="cl-setting-intro">
                <p class="cl-setting-breadcrumb">Akun <span aria-hidden="true">/</span> {active}</p>
                <h1>Pengaturan akun.</h1>
                <p>Kelola identitas, keamanan, dan preferensi akun Cutlane kamu.</p>
            </div>
            <div class="cl-setting-content">{@render children?.()}</div>
        </main>
    </div>
</div>
