<script setup>
import { nextTick, ref } from 'vue';
import BaseButton from '../BaseButton.vue';
import PagePanel from '../PagePanel.vue';

// A guide that shows one step at a time. The slots "step-1", "step-2" and so on hold the content;
// "finish" holds the button that takes the place of Next on the last step.
defineProps({
    title: { type: String, required: true },
    description: { type: String, required: true },
    // The short name of each step, in order.
    steps: { type: Array, required: true },
});

const currentStep = ref(1);
const stepSections = ref([]);

// Next and Back sit below the text, so the reader is taken to the start of the new step.
async function moveTo(step) {
    currentStep.value = step;
    await nextTick();
    stepSections.value[step - 1].focus();
}
</script>

<template>
    <PagePanel id="integration" :title="title" :description="description">
        <ol class="guide-steps">
            <li v-for="(label, index) in steps" :key="label">
                <button type="button" class="guide-steps__button" :aria-current="currentStep === index + 1 ? 'step' : undefined" @click="currentStep = index + 1">
                    <span class="guide-steps__number">{{ index + 1 }}</span>
                    <span>{{ label }}</span>
                </button>
            </li>
        </ol>
        <section v-for="(label, index) in steps" :key="label" ref="stepSections" class="guide-step stack" tabindex="-1" :aria-label="label" :hidden="currentStep !== index + 1">
            <slot :name="`step-${index + 1}`" />
        </section>
        <div class="actions">
            <BaseButton v-if="currentStep > 1" type="button" variant="secondary" @click="moveTo(currentStep - 1)">Back</BaseButton>
            <BaseButton v-if="currentStep < steps.length" type="button" class="actions__end" @click="moveTo(currentStep + 1)">Next</BaseButton>
            <slot v-else name="finish" />
        </div>
    </PagePanel>
</template>
