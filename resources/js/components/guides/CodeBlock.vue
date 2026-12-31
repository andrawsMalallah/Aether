<script setup>
import CopyButton from '../CopyButton.vue';

defineProps({ code: { type: String, required: true } });
</script>

<template>
    <!-- The button sits beside the code, not inside it: the code box scrolls and would cut its tooltip off. -->
    <div class="code-block">
        <pre class="code code--copyable"><code>{{ code }}</code></pre>
        <CopyButton class="code-block__copy" :value="code" label="Copy code" />
    </div>
</template>
