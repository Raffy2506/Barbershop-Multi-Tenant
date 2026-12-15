<script lang="ts">
    import { themeState } from '@/lib/theme.svelte';
    import type { Appearance } from '@/types';
    const { appearance, updateAppearance } = themeState();
    const themes: {value:Appearance; label:string; description:string}[] = [
        {value:'light',label:'Terang',description:'Latar putih dan aksen forest.'},
        {value:'dark',label:'Gelap',description:'Charcoal dengan aksen forest dan sage.'},
        {value:'system',label:'Sistem',description:'Ikuti preferensi perangkat.'},
    ];
</script>
<div class="cl-setting-themes" role="group" aria-label="Preferensi tema">
    {#each themes as theme (theme.value)}
        <button type="button" class="cl-setting-theme" class:selected={appearance.value===theme.value} aria-pressed={appearance.value===theme.value} onclick={()=>updateAppearance(theme.value)}>
            <span class="cl-theme-preview {theme.value}" aria-hidden="true"><span class="cl-theme-top"></span><span class="cl-theme-side"></span><span class="cl-theme-body"><i></i><i></i><i></i></span></span>
            <span class="cl-theme-caption"><strong>{theme.label}</strong><span class="cl-theme-check" aria-hidden="true">{appearance.value===theme.value?'✓':''}</span></span><small>{theme.description}</small>
        </button>
    {/each}
</div>
