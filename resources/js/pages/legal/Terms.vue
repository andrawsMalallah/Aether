<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import OperatorContact from '../../components/OperatorContact.vue';
import PagePanel from '../../components/PagePanel.vue';
import { route } from '../../routes';
</script>

<template>
    <AppLayout title="Terms of service" reading>
        <p class="muted">Last changed on 31 December 2026.</p>
        <p>These are the rules for using Aether. You agree to them when you create an account. “We” means Aether Support, which runs Aether.</p>

        <PagePanel title="What Aether is">
            <p>Aether gives you one account for signing in to different apps. Most of those apps belong to other people and have their own terms and privacy policies. We are not responsible for what those apps do.</p>
        </PagePanel>

        <PagePanel title="Your account">
            <ul>
                <li>You must be at least 16 years old.</li>
                <li>Use an email address that is yours, and keep it up to date. We need it to reach you and to let you back in.</li>
                <li>Keep your password and recovery codes to yourself, and do not share your account.</li>
                <li>If someone else used your account, change your password and <Link :href="route('report')">tell us</Link>.</li>
            </ul>
        </PagePanel>

        <PagePanel title="Connected apps">
            <p>Look at the name, the web address and what the app asks for before you press Allow. When Aether shows an app’s name, an administrator has looked at that name, the logo and the addresses. It does not mean that we recommend the app.</p>
            <p>You can disconnect an app at any time under <Link :href="route('account.connected-apps.index')">Connected apps</Link>. It keeps what it already received, and you may stay signed in there for a while.</p>
        </PagePanel>

        <PagePanel title="What is not allowed">
            <ul>
                <li>pretending to be another person, company or app</li>
                <li>collecting passwords or codes of other people</li>
                <li>getting into accounts, apps or data that are not yours</li>
                <li>sending spam, spreading harmful software or breaking the law</li>
                <li>overloading Aether or getting around its limits</li>
            </ul>
            <p>You may look for security problems with your own accounts and apps, as described under <Link :href="route('report')">Report a problem</Link>.</p>
        </PagePanel>

        <PagePanel title="If you register apps">
            <ul>
                <li>Give your app its real name and logo, and use only web addresses you control.</li>
                <li>Never ask people for their Aether password.</li>
                <li>Ask only for the permissions your app needs, and use what you receive only for what you told people.</li>
                <li>Keep your client secret private, and get a new one if someone else may have seen it.</li>
                <li>You are responsible for your app and for the information it receives. Follow the privacy laws that apply to you.</li>
            </ul>
        </PagePanel>

        <PagePanel title="Suspension">
            <p>We can suspend an account or an app that breaks these terms, puts others at risk or has to be stopped by law. A suspended account cannot sign in, and its apps stop working. We send an email when it happens. If you think it is a mistake, write to us.</p>
        </PagePanel>

        <PagePanel title="Closing your account">
            <p>You can delete your account under <Link :href="route('account.export.index')">Your data</Link>. If you registered apps, delete those first. Your account closes at once. You can sign in and cancel within 30 days. After that we erase your account details, within 37 days of your request.</p>
        </PagePanel>

        <PagePanel title="What we can and cannot promise">
            <p>Aether is free. We work to keep it safe and available, but we cannot promise that it always works or never has mistakes. We may change, limit or stop parts of it. Do not make Aether your only way into something you cannot do without.</p>
            <p>As far as the law allows, we are not responsible for loss that comes from Aether not working, from connected apps, or from someone using your account because your password was not kept private.</p>
            <p>Nothing here limits responsibility that the law does not let us limit, or the rights you have as a consumer where you live.</p>
        </PagePanel>

        <PagePanel title="Changes and contact">
            <p>If these terms change, the new text and its date appear on this page. If you do not agree with a change, you can delete your account.</p>
            <p>If something goes wrong between us, write to us first so we can try to solve it: <OperatorContact />. How we handle your information is in the <Link :href="route('privacy')">Privacy policy</Link>.</p>
        </PagePanel>
    </AppLayout>
</template>
