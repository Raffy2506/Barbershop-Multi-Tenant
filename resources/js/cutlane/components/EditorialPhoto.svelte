<script lang="ts">
    import { onMount } from 'svelte';
    let { src, alt, caption = '', parallax = 0.18 }: { src: string; alt: string; caption?: string; parallax?: number } = $props();
    let host: HTMLDivElement;
    let failed = $state(false);
    let ready = $state(false);
    onMount(() => {
        let frame = 0;
        const motion = matchMedia('(prefers-reduced-motion: reduce)');
        const update = () => {
            frame = 0;
            const r = host.getBoundingClientRect();
            const shift = motion.matches ? 0 : Math.max(-r.height * .18, Math.min(r.height * .18, (innerHeight / 2 - r.top - r.height / 2) * parallax));
            host.style.setProperty('--photo-shift', `${shift}px`);
        };
        const queue = () => { if (!frame) frame = requestAnimationFrame(update); };
        window.addEventListener('scroll', queue, { passive: true }); window.addEventListener('resize', queue); motion.addEventListener('change', queue); queue();
        return () => { window.removeEventListener('scroll', queue); window.removeEventListener('resize', queue); motion.removeEventListener('change', queue); cancelAnimationFrame(frame); };
    });
</script>
<div class="cl-editorial-photo" class:ready bind:this={host}>
    {#if !failed}<img {src} {alt} loading="lazy" onload={()=>ready=true} onerror={()=>failed=true}/>{/if}
    {#if failed}<div class="cl-photo-fallback"><span>cutlane<span>.</span></span><small>Fotografi ilustrasi tidak tersedia</small></div>{/if}
    {#if caption}<span class="cl-photo-caption">{caption}</span>{/if}
</div>
