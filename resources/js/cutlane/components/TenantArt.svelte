<script lang="ts">
    let { name, index = 0 }: { name: string; index?: number } = $props();
    const colors = ['#283d32','#e7e3d9','#dce5df','#20211f'];
    let dark = $derived(index%4===0||index%4===3);
</script>
<div class="cl-art cl-tenant-type" class:dark-art={dark} style:background={colors[index%colors.length]}>
    <strong>{name}<span>.</span></strong><small>Barbershop independen</small>
</div>
