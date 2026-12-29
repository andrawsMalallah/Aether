<script setup>
import CodeBlock from './CodeBlock.vue';

const props = defineProps({
    application: { type: Object, required: true },
    integration: { type: Object, required: true },
    examples: { type: Object, required: true },
});

const installCommands = `composer require "laravel/socialite:^5.31" "socialiteproviders/openidconnect:^1.0.1"
composer audit`;
const environmentSettings = `AETHER_ISSUER=${props.integration.issuer}
AETHER_CLIENT_ID=${props.application.id}
AETHER_CLIENT_SECRET=<your private client secret>
AETHER_REDIRECT_URI=https://your-app.example/auth/aether/callback
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
QUEUE_CONNECTION=database`;
const workerCommands = `php artisan config:clear
php artisan queue:work --tries=5 --timeout=30`;
</script>

<template>
    <details>
        <summary>Using Laravel? Follow our example</summary>
        <p>Code you can copy into your own Laravel 13 / PHP 8.3 app to try Aether sign-in. It uses Socialite and an OpenID Connect driver to check the sign-in response, then keeps the validated identity in a server session for fifteen minutes.</p>
        <p>This example does not create local users, sign them into Laravel's auth guard or refresh tokens. In a full app, connect the validated issuer and subject to a local user, then apply your normal access rules. Do not link accounts by email alone.</p>
        <h3>1. Prepare your client app</h3>
        <p>Run these commands in your app's project folder, not in Aether:</p>
        <CodeBlock :code="installCommands" />
        <p>Replace <code>your-app.example</code> with your HTTPS domain. Save <code>https://your-app.example/auth/aether/callback</code> as a callback on this Web application and enable <code>openid</code>. Add <code>profile</code> or <code>email</code> only if you need them. While the app is Testing, use its verified owner account.</p>
        <p>Copy the settings below into your app's private environment file. The address and client ID of this app are already filled in; add the secret you saved when registering it. Keep that file out of source control.</p>
        <p>This example needs server-side sessions and a background queue for token cleanup. Configure the database tables or other storage those services need using your app's normal setup. Do not use cookie sessions or the sync queue. Keep HTTPS certificate checks enabled; trust your local development certificate in PHP rather than disabling verification.</p>
        <CodeBlock :code="environmentSettings" />
        <p>Create <code>config/oidc.php</code> with the following settings. The package registers the <code>oidc_aether</code> driver automatically. Keep its requested scopes within the permissions enabled for your app.</p>
        <CodeBlock :code="examples['oidc.php']" />
        <h3>2. Check the return from Aether</h3>
        <p>Create <code>app/Http/Requests/AetherExampleCallbackRequest.php</code>. This checks the callback fields and shows a safe error if they are invalid. It does not save the sign-in code or state as old form input.</p>
        <CodeBlock :code="examples['AetherExampleCallbackRequest.php']" />
        <h3>3. Clean up tokens in the background</h3>
        <p>Create <code>app/Jobs/RevokeAetherExampleToken.php</code>. This example only needs the user's identity, so it queues token revocation after validating sign-in. Aether also revokes the refresh token associated with that access token; neither is kept in the session.</p>
        <p>The job is encrypted because it carries credentials. Keep credentials, callback queries and job arguments out of logs and monitoring. Check failed jobs and retry cleanup after fixing any connection problem.</p>
        <CodeBlock :code="examples['RevokeAetherExampleToken.php']" />
        <h3>4. Add the controller and routes</h3>
        <p>Create <code>app/Http/Controllers/AetherExampleController.php</code>. It starts sign-in, handles the callback and saves only the validated identity. Keep the library's session, PKCE, nonce and token-signature checks enabled; do not use <code>stateless()</code>.</p>
        <CodeBlock :code="examples['AetherExampleController.php']" />
        <p>Add these routes to <code>routes/web.php</code>, preserving existing routes.</p>
        <CodeBlock :code="examples['web.php']" />
        <p>Create <code>resources/views/aether-example.blade.php</code>.</p>
        <CodeBlock :code="examples['aether-example.blade.php']" />
        <h3>5. Run and check the flow</h3>
        <p>After configuring the client, clear its cached configuration and start its queue worker in a separate terminal.</p>
        <CodeBlock :code="workerCommands" />
        <p>Open <code>https://your-app.example/aether-example</code>. Try sign-in, deny permission and retry, allow permission, then sign out. Reloading a callback must not reuse its code. The example asks for sign-in again after fifteen minutes.</p>
        <p>Signing out ends this app's session. Aether stays signed in, so the next sign-in may not ask for a password. Token cleanup runs separately; suspending the app does not automatically end a local session it already created.</p>
        <p>Before using this in a full app, add a unique issuer/subject user mapping, Laravel's normal auth guard and resource policies. The example's session key alone must not grant access to existing routes. If you need ongoing API access, add encrypted token storage, coordinated refreshes and queued revocation on logout.</p>
        <p>Package reference: <a href="https://socialiteproviders.com/OpenIDConnect/">Socialite OpenID Connect</a>. Queue reference: <a href="https://laravel.com/docs/13.x/queues#encrypted-jobs">Laravel encrypted jobs</a>.</p>
    </details>
</template>
