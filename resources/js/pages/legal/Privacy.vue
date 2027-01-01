<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import FactItem from '../../components/FactItem.vue';
import FactList from '../../components/FactList.vue';
import OperatorContact from '../../components/OperatorContact.vue';
import PagePanel from '../../components/PagePanel.vue';
import { route } from '../../routes';
</script>

<template>
    <AppLayout title="Privacy policy" reading>
        <p class="muted">Last changed on 31 December 2026.</p>
        <p>Aether is one account for signing in to different apps. It is run by Aether Support, which is responsible for the information described here. Aether shows no ads, does not sell your information and does not follow you around the web.</p>

        <PagePanel title="What Aether stores">
            <ul>
                <li><strong>Your account:</strong> your name, your email address and, if you add one, your photo. Your password is stored only in a scrambled form that cannot be turned back.</li>
                <li><strong>Two-factor authentication:</strong> if you turn it on, the encrypted key and recovery codes that check your second step.</li>
                <li><strong>Your sign-ins:</strong> the IP address, browser and last activity of each device where you are signed in.</li>
                <li><strong>Your apps:</strong> which apps you allowed, what they may see, and records of the sign-ins to them.</li>
                <li><strong>Account history:</strong> security events such as sign-ins and changed passwords, with the time, IP address and browser.</li>
                <li><strong>Visits without an account:</strong> the IP address and browser, for two hours, to keep the pages working and safe.</li>
                <li><strong>For developers:</strong> the names, web addresses, logos and settings of the apps you register.</li>
            </ul>
        </PagePanel>

        <PagePanel title="Why Aether uses it">
            <ul>
                <li><strong>To give you your account:</strong> signing you in, connecting your apps and sending the emails this needs. Without this information there can be no account.</li>
                <li><strong>To keep accounts safe:</strong> noticing and stopping misuse, warning you about new sign-ins and finding out what happened. This is in your interest and ours.</li>
                <li><strong>Because you agreed:</strong> an app gets your details when you press Allow. You can take that back at any time.</li>
            </ul>
        </PagePanel>

        <PagePanel title="What connected apps receive">
            <p>An app always gets an ID that stands for your account. It gets your name and your email address only if it has permission for them. The Allow page shows what an app asks for.</p>
            <p>Apps that Aether Support runs itself can skip the Allow page. They are not listed under Connected apps unless you allowed them yourself.</p>
            <p>Apps never get your password, your two-factor codes or your photo from Aether.</p>
            <p>Each app is responsible for what it receives and has its own privacy policy. Disconnecting an app under <Link :href="route('account.connected-apps.index')">Connected apps</Link> ends its access through Aether. It does not delete what the app already has, and you may stay signed in there for a while.</p>
        </PagePanel>

        <PagePanel title="Who else handles it">
            <p>Aether uses these services. Each gets only what it needs for its task, and may handle it in another country.</p>
            <FactList>
                <FactItem label="Northflank">Runs Aether and its database.</FactItem>
                <FactItem label="Neon">Stores files: photos, app logos and data exports.</FactItem>
                <FactItem label="Brevo">Delivers our emails, so it handles your email address and the text of the email.</FactItem>
                <FactItem label="Have I Been Pwned">Tells us whether a new password is known from a leak. It gets the first five characters of a scrambled form of the password, never the password, your name or your email address.</FactItem>
            </FactList>
            <p>Administrators of Aether can see your account details, your account history and the apps you own. They cannot see your password. We also share information when the law requires it.</p>
        </PagePanel>

        <PagePanel title="How long Aether keeps it">
            <FactList>
                <FactItem label="Your account">Until you delete it. An account whose email address is never confirmed is removed after 90 days.</FactItem>
                <FactItem label="Sign-ins on your devices">Two hours without use, or up to 30 days if you chose “Keep me signed in”.</FactItem>
                <FactItem label="Records of sign-ins to apps">30 days after they expire.</FactItem>
                <FactItem label="Account history">One year.</FactItem>
                <FactItem label="Data exports">24 hours after the file is ready.</FactItem>
                <FactItem label="Deleted apps of developers">30 days, so they can be restored.</FactItem>
            </FactList>
            <p>A cleanup removes old records once a week, so something can stay up to a week longer than stated here.</p>
        </PagePanel>

        <PagePanel title="When you delete your account">
            <p>Your account closes at once. You can sign in and cancel within 30 days. After that we erase your account details, within 37 days of your request.</p>
            <p>Your account history stays until it is a year old, but without your name, email address, IP address and browser. Backups made earlier can hold your details until newer ones replace them.</p>
            <p>Connected apps and emails you already received are not deleted.</p>
        </PagePanel>

        <PagePanel title="Cookies">
            <p>Aether uses only cookies it needs to work, so it does not ask about them:</p>
            <ul>
                <li>one that keeps you signed in while you use Aether, and one that protects forms against misuse</li>
                <li>one for “Keep me signed in”, if you choose it, for up to 30 days</li>
                <li>one that remembers a browser you signed in with for 90 days, so we only warn you about new ones</li>
            </ul>
            <p>If you choose a light or dark theme, your browser remembers that. We do not receive it.</p>
        </PagePanel>

        <PagePanel title="Your choices and rights">
            <ul>
                <li>See and correct your details on your <Link :href="route('account.profile')">profile</Link>.</li>
                <li>Download a copy, or delete your account, under <Link :href="route('account.export.index')">Your data</Link>.</li>
                <li>Take back an app’s access under <Link :href="route('account.connected-apps.index')">Connected apps</Link>.</li>
                <li>Ask us to limit how we use your information, or object to it.</li>
            </ul>
            <p>You can also complain to the data protection authority where you live.</p>
        </PagePanel>

        <PagePanel title="Young people">
            <p>Aether is for people aged 16 and over. If you think someone younger has an account, tell us and we will remove it.</p>
        </PagePanel>

        <PagePanel title="Changes and contact">
            <p>If this policy changes, the new text and its date appear on this page.</p>
            <p>For questions or a request about your information, write to <OperatorContact />. To report an app or a security problem, see <Link :href="route('report')">Report a problem</Link>. The rules for using Aether are in the <Link :href="route('terms')">Terms of service</Link>.</p>
        </PagePanel>
    </AppLayout>
</template>
