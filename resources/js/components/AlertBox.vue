<script setup>
defineProps({ tone: { type: String, default: 'info' } });
</script>

<!-- The span keeps text and inline code together; the alert itself lays out its icon in columns.
     The slot "action" holds a button for what the message asks. A paragraph cannot hold a dialog. -->
<template>
    <component :is="$slots.action ? 'div' : 'p'" :class="['alert', { 'alert--warning': tone === 'warning', 'alert--action': $slots.action }]">
        <span><slot /></span>
        <slot name="action" />
    </component>
</template>
