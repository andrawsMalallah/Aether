<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppLayout from '../../layouts/AppLayout.vue';
import PagePanel from '../../components/PagePanel.vue';

const themes = [['light', 'Light'], ['dark', 'Dark'], ['system', 'Match device']];
// theme.js is loaded before Vue on every page and keeps the choice.
const chosen = ref(window.aetherTheme.choice());
const choose = (theme) => window.aetherTheme.choose(theme);
// The choice can also change in another tab.
const readChoice = () => {
    chosen.value = window.aetherTheme.choice();
};

onMounted(() => window.addEventListener('storage', readChoice));
onBeforeUnmount(() => window.removeEventListener('storage', readChoice));
</script>

<template>
    <AppLayout title="Preferences" description="Choose how Aether looks. The choice is saved in this browser.">
        <PagePanel title="Appearance">
            <fieldset class="theme-choices" aria-label="Theme">
                <label v-for="[theme, themeLabel] in themes" :key="theme" class="theme-choice">
                    <span :class="['theme-choice__preview', `theme-choice__preview--${theme}`]" aria-hidden="true" />
                    <span class="theme-choice__name">
                        <input v-model="chosen" type="radio" name="theme" :value="theme" @change="choose(theme)">
                        {{ themeLabel }}
                    </span>
                </label>
            </fieldset>
        </PagePanel>
    </AppLayout>
</template>
