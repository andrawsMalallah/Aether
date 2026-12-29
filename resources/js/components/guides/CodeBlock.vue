<script setup>
import { copyText } from '../../composables/useCopy';

defineProps({ code: { type: String, required: true } });
</script>

<template>
    <pre class="code code--copyable"><code>{{ code }}</code><button type="button" class="code__copy" @click="copyText(code)">Copy</button></pre>
</template>
