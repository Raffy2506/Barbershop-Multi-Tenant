<script lang="ts">
    let { busy = false, error = '', retry, empty = false }: {
        busy?: boolean;
        error?: string;
        retry?: () => void;
        empty?: boolean;
    } = $props();
</script>
{#if error}<div class="cl-error" role="alert"><p>{error}</p>{#if retry}<button class="cl-btn secondary" onclick={retry}>Coba lagi</button>{/if}</div>{:else if busy}<div class="cl-empty" role="status">Memuat data…</div>{:else if empty}<div class="cl-empty">Belum ada data.</div>{/if}
