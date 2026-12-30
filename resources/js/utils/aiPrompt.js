/*
 * The task a developer hands to an AI coding agent. It is pasted into another service, so it holds only
 * values that are safe to share: the client secret is never in it, the agent reads it from the environment.
 */
const bullets = (lines) => lines.map((line) => `- ${line}`).join('\n');

const secretLine = 'Client secret: read it from the environment variable AETHER_CLIENT_SECRET. I will set it myself. Never ask me for it, and never put it in code, logs or version control.';
const publicLine = 'This is a public client: it has no client secret. Never add one.';
const conventionLine = 'Read how this project already handles sign-in, sessions and settings, and follow its conventions.';
const libraryLine = 'Use a well-maintained OpenID Connect library for this stack. Do not write your own token or signature checks.';
const signInLine = 'Authorization code flow with PKCE (S256). Make a new state, nonce and code_verifier for each sign-in and use each once.';
const idTokenLine = 'Check the ID token: RS256 signature, iss, aud, expiry and nonce. UserInfo must have the same sub.';
const identityLine = 'Identify people by iss and sub together, never by email address alone.';
const refreshLine = 'Refresh one request at a time, save both new tokens together and never reuse an old refresh token.';

function machinePrompt(application, integration) {
    return {
        task: 'Connect this service to Aether with the OAuth 2.0 client credentials grant. Nobody signs in.',
        details: [
            `Issuer: ${integration.issuer}`,
            `Token endpoint: ${integration.token_endpoint}`,
            `Revocation endpoint: ${integration.revocation_endpoint}`,
            `Client ID: ${application.id}`,
            secretLine,
            `Approved scopes: ${Object.keys(application.scopes).join(' ') || 'none yet, an Aether administrator has to approve them first'}`,
        ],
        build: [conventionLine, 'Add a small client that asks for a token and calls the API with it.'],
        rules: [
            'Get a token with a form POST to the token endpoint: grant_type=client_credentials, client_id, client_secret and scope.',
            'Send “Authorization: Bearer <access token>” to the API, over HTTPS only.',
            'There is no refresh token or ID token. Ask for a new token when the old one expires.',
            'Keep the secret and tokens on the server: never in browser code, web addresses or logs.',
            'To give a token back, POST client_id, client_secret and token to the revocation endpoint.',
        ],
        done: 'Tell me what you changed and how to test one call.',
    };
}

function signInPrompt(application, integration) {
    const { confidential, mobile } = application;
    const addresses = application.redirect_uris;
    const revoke = `the revocation endpoint ${integration.revocation_endpoint}`;
    let build = ['Add a “Sign in with Aether” button, a route that starts sign-in, the callback at the redirect URI, and sign-out.'];
    let rules;

    if (confidential) {
        rules = [
            signInLine,
            'Exchange the code from the server, with the client ID and secret in the header or the form body, never in the URL.',
            idTokenLine,
            identityLine,
            'Start a new session ID after sign-in. Encrypt any tokens you keep and never log them.',
            refreshLine,
            `On sign-out, clear the session and revoke the tokens at ${revoke}. Clear the session even if revoking fails.`,
        ];
    } else if (mobile) {
        build = ['Add a “Sign in with Aether” button, handle the link that returns to the app, and add sign-out.'];
        rules = [
            'Open Aether in the phone’s own browser, never in a web view inside the app.',
            'The redirect URI is an https universal link (iPhone) or app link (Android). Custom schemes such as myapp:// do not work.',
            signInLine,
            'Exchange the code with client_id only, without a secret.',
            idTokenLine,
            identityLine,
            'Keep tokens in the phone’s secure storage, never in plain files or logs. Any API must check the access token itself.',
            refreshLine,
            `On sign-out, revoke the tokens at ${revoke} and clear them from the phone, even if revoking fails.`,
        ];
    } else {
        rules = [
            signInLine,
            'Exchange the code from the browser with client_id only: no secret and no cookies. Then remove the code from the address bar.',
            idTokenLine,
            identityLine,
            'Keep tokens in memory only, never in the browser’s storage. Any API of your own must check the access token itself.',
            refreshLine,
            `On sign-out, clear the app’s session and revoke the tokens at ${revoke}, clearing the session even if revoking fails.`,
        ];
    }

    let done = 'Tell me what you changed and how to test it: sign in, press Deny and see a clear message, and sign out.';
    if (!confidential && !mobile) {
        done += ' Also remind me: “Add a return address for every web address this app runs on. Aether allows connections only from those.”';
    }

    return {
        task: `Add “Sign in with Aether” to this ${mobile ? 'mobile app' : 'web application'}. Aether is an OpenID Connect provider.`,
        details: [
            `Issuer: ${integration.issuer}`,
            `Discovery URL: ${integration.issuer}/.well-known/openid-configuration`,
            `Client ID: ${application.id}`,
            confidential ? secretLine : publicLine,
            `Redirect ${addresses.length > 1 ? 'URIs' : 'URI'} (use exactly, character for character): ${addresses.join(', ')}`,
            `Scopes: ${Object.keys(application.scopes).join(' ')}`,
        ],
        build: [conventionLine, libraryLine, ...build],
        rules,
        done,
    };
}

export function aiPrompt(application, integration) {
    const { task, details, build, rules, done } = (application.machine ? machinePrompt : signInPrompt)(application, integration);

    return [
        task,
        `About this app\n${bullets(details)}`,
        `What to build\n${bullets(build)}`,
        `Rules you must follow\n${bullets(rules)}`,
        done,
    ].join('\n\n');
}
