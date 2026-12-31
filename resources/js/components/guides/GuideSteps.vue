<script setup>
import { ref } from 'vue';
import PagePanel from '../PagePanel.vue';

// A guide as a line of numbered steps with one open at a time; pressing a step's name opens it.
// The slots "step-1", "step-2" and so on hold the content, and "finish" a button for the last step.
defineProps({
    title: { type: String, required: true },
    description: { type: String, required: true },
    // The short name of each step, in order.
    steps: { type: Array, required: true },
});

const currentStep = ref(1);
</script>

<template>
    <PagePanel aria-labelledby="integration-title">
        <!-- The tab already names this part on screen. -->
        <h2 id="integration-title" class="visually-hidden">{{ title }}</h2>
        <p class="muted">{{ description }}</p>
        <ol class="timeline">
            <li v-for="(label, index) in steps" :key="label" class="timeline__step">
                <button type="button" class="timeline__button" :aria-expanded="currentStep === index + 1" :aria-controls="`guide-step-${index + 1}`"
                    :aria-current="currentStep === index + 1 ? 'step' : undefined" @click="currentStep = index + 1">
                    <span class="timeline__number">{{ index + 1 }}</span>
                    <span>{{ label }}</span>
                </button>
                <div :id="`guide-step-${index + 1}`" class="timeline__body stack" role="group" :aria-label="label" :hidden="currentStep !== index + 1">
                    <slot :name="`step-${index + 1}`" />
                    <div v-if="index === steps.length - 1 && currentStep === index + 1" class="actions">
                        <slot name="finish" />
                    </div>
                </div>
            </li>
        </ol>
    </PagePanel>
</template>
