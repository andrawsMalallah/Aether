// The task handed to an AI coding agent. It names the client ID and secret but never holds them.
import { asLine, browserRules, machineRules, mobileRules, webRules } from './integrationRules';

const bullets = (lines) => lines.map((line) => `- ${line}`).join('\n');

const clientIdLine = 'Client ID: read it from the environment variable AETHER_CLIENT_ID. I will set it myself. Never ask me for it, and never write it in code.';
// A build for a browser or a phone only passes on settings that it is told about.
const browserClientIdLine = `${clientIdLine} If the build tool needs a prefix to pass it to the browser, such as VITE_, add that and tell me the full name.`;
const mobileClientIdLine = `${clientIdLine} Pass it to the app when it is built.`;
const secretLine = 'Client secret: read it from the environment variable AETHER_CLIENT_SECRET. I will set it myself. Never ask me for it, and never put it in code, logs or version control.';
const publicLine = 'This is a public client: it has no client secret. Never add one.';
const conventionLine = 'Read how this project already handles sign-in, sessions and settings, and follow its conventions.';
const libraryLine = 'Use a well-maintained OpenID Connect library for this stack. Do not write your own token or signature checks.';
const identityLine = 'Identify people by iss and sub together, never by email address alone.';

function machinePrompt(application, integration) {
    return {
        task: 'Connect this service to Aether with the OAuth 2.0 client credentials grant. Nobody signs in.',
        details: [
            `Issuer: ${integration.issuer}`,
            `Token endpoint: ${integration.token_endpoint}`,
            `Revocation endpoint: ${integration.revocation_endpoint}`,
            clientIdLine,
            secretLine,
            `Approved scopes: ${Object.keys(application.scopes).join(' ') || 'none yet, an Aether administrator has to approve them first'}`,
        ],
        build: [conventionLine, 'Add a small client that asks for a token and calls the API with it.'],
        rules: [
            asLine(machineRules.getToken),
            asLine(machineRules.callApi),
            asLine(machineRules.expiry),
            'Keep the secret and tokens on the server: never in browser code, web addresses or logs.',
            asLine(machineRules.revoke),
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
            asLine(webRules.signIn),
            asLine(webRules.codeExchange),
            asLine(webRules.idToken),
            identityLine,
            asLine(webRules.session),
            asLine(webRules.refresh),
            `On sign-out, clear the session and revoke the tokens at ${revoke}. Clear the session even if revoking fails.`,
        ];
    } else if (mobile) {
        build = ['Add a “Sign in with Aether” button, handle the link that returns to the app, and add sign-out.'];
        rules = [
            'Open Aether in the person’s own browser, never in a web view inside the app.',
            'On a phone, the redirect URI is an https universal link (iPhone) or app link (Android). Custom schemes such as myapp:// do not work.',
            'On a computer, listen on a free port of 127.0.0.1 only while the person signs in. Only the port may differ from the registered redirect URI. Send the same one in both requests.',
            asLine(mobileRules.signIn),
            asLine(mobileRules.codeExchange),
            asLine(mobileRules.idToken),
            identityLine,
            'Keep tokens in the secure storage of the phone or computer, never in plain files or logs.',
            asLine(mobileRules.ownApi),
            asLine(mobileRules.refresh),
            `On sign-out, revoke the tokens at ${revoke} and clear them from the device, even if revoking fails.`,
        ];
    } else {
        rules = [
            asLine(browserRules.signIn),
            asLine(browserRules.codeExchange),
            asLine(browserRules.idToken),
            identityLine,
            'Keep tokens in memory only, never in the browser’s storage.',
            asLine(browserRules.ownApi),
            asLine(browserRules.refresh),
            `On sign-out, clear the app’s session and revoke the tokens at ${revoke}, clearing the session even if revoking fails.`,
        ];
    }

    let done = 'Tell me what you changed and how to test it: sign in, press Deny and see a clear message, and sign out.';
    if (!confidential && !mobile) {
        done += ' Also remind me: “Add a return address for every web address this app runs on. Aether allows connections only from those.”';
    }

    return {
        task: `Add “Sign in with Aether” to this ${mobile ? 'installed app' : 'web application'}. Aether is an OpenID Connect provider.`,
        details: [
            `Issuer: ${integration.issuer}`,
            `Discovery URL: ${integration.issuer}/.well-known/openid-configuration`,
            ...(confidential ? [clientIdLine, secretLine] : [mobile ? mobileClientIdLine : browserClientIdLine, publicLine]),
            `Redirect ${addresses.length > 1 ? 'URIs' : 'URI'} (use exactly, character for character): ${addresses.join(', ')}`,
            `Scopes: ${Object.keys(application.scopes).join(' ')}`,
        ],
        build: [conventionLine, libraryLine, ...build],
        rules: [
            ...rules, ...aetherSignOutLine(application, integration),
            asLine(webRules.errors),
        ],
        done,
    };
}

/** One line of the task, so that the agent adds it only when the developer registered an address for it. */
function aetherSignOutLine(application, integration) {
    const addresses = application.post_logout_redirect_uris;

    return addresses.length === 0 ? [] : [
        `After that, offer to sign out of Aether too: open ${integration.end_session_endpoint} in the browser with id_token_hint, client_id, post_logout_redirect_uri (exactly ${addresses.join(' or ')}) and a new state, and check that state when the person comes back.`,
    ];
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
