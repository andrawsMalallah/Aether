<script setup>
defineProps({ status: { type: String, required: true } });

// The colour follows the status word, so every screen shows a status the same way.
const tones = {
    Live: 'success', On: 'success', Ready: 'success', Verified: 'success', 'This session': 'success',
    Testing: 'warning', Unverified: 'warning', Preparing: 'warning',
    Suspended: 'danger', Revoked: 'danger', Failed: 'danger', Unavailable: 'danger',
};
</script>

<template>
    <span :class="['badge', tones[status] && `badge--${tones[status]}`]">{{ status }}</span>
</template>
