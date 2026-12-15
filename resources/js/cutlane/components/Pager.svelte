<script lang="ts">
    let { current, last, change, busy = false }: {
        current: number;
        last: number;
        change: (n: number) => void;
        busy?: boolean;
    } = $props();
</script>
{#if last>1}<div class="cl-pager"><button class="cl-btn secondary" disabled={busy||current<=1} onclick={()=>change(current-1)}>← Sebelumnya</button><span>{current} / {last}</span><button class="cl-btn secondary" disabled={busy||current>=last} onclick={()=>change(current+1)}>Berikutnya →</button></div>{/if}
