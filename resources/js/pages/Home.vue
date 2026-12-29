<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppHeader from '../components/AppHeader.vue';
import BaseButton from '../components/BaseButton.vue';
import SkyBackground from '../components/SkyBackground.vue';
import ToastRegion from '../components/ToastRegion.vue';
import GuardDemo from '../components/home/GuardDemo.vue';
import IntegrationDemo from '../components/home/IntegrationDemo.vue';
import LandingSection from '../components/home/LandingSection.vue';
import OrbitDemo from '../components/home/OrbitDemo.vue';
import StoryDemo from '../components/home/StoryDemo.vue';
import { route } from '../routes';

defineProps({ issuer: { type: String, required: true } });

const page = usePage();
const signedIn = computed(() => Boolean(page.props.auth?.user));
</script>

<template>
    <Head :title="signedIn ? 'Welcome back' : 'Sign in once, stay in charge'" />
    <a class="skip-link" href="#main-content">Skip to content</a>
    <AppHeader />
    <main v-if="signedIn" id="main-content">
        <SkyBackground class="sky--hero sky--screen">
            <div class="hero">
                <h1>Welcome back.</h1>
                <p>Manage your profile, security and the applications that can use your account.</p>
                <div class="actions actions--centred">
                    <BaseButton :href="route('account.overview')">Open your account</BaseButton>
                </div>
            </div>
        </SkyBackground>
    </main>
    <template v-else>
        <main id="main-content">
            <SkyBackground class="sky--hero">
                <div class="hero">
                    <h1>Sign in once.<br>Stay in charge.</h1>
                    <p>One Aether account opens every app that trusts it, and you can see and withdraw what each of them knows.</p>
                    <div class="wide-only"><OrbitDemo /></div>
                </div>
            </SkyBackground>

            <LandingSection id="how" heading-id="how-title" title="Nothing is shared before you say so." description="An app sends you to Aether. You read what it asks for. Then you decide.">
                <StoryDemo />
            </LandingSection>
            <LandingSection heading-id="guard-title" title="Your account, guarded." description="Add a second step, see where you are signed in, and end anything you do not recognise.">
                <GuardDemo />
            </LandingSection>
            <LandingSection id="developers" class="wide-only" heading-id="developers-title" title="Add “Sign in with Aether” to your app."
                description="Tell us about your app, copy a few details, and people can sign in with their Aether account. No new passwords for you to look after.">
                <IntegrationDemo :issuer="issuer" />
            </LandingSection>

            <SkyBackground class="closing">
                <h2>Your name, your rules.</h2>
                <div class="actions actions--centred">
                    <BaseButton :href="route('register')">Create an account</BaseButton>
                </div>
            </SkyBackground>
        </main>
        <footer class="site-footer">
            <span>@ Aether by Andraws Malallah</span>
            <!-- Shorter names on small screens, so the footer fits on one line. -->
            <Link :href="route('terms')">Terms<span class="wide-only"> of service</span></Link>
            <Link :href="route('privacy')">Privacy<span class="wide-only"> policy</span></Link>
        </footer>
    </template>
    <ToastRegion />
</template>
