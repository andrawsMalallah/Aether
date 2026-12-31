/*
 * What an app that connects to Aether must do, one entry per rule. The Advanced tab shows these rules and the
 * prompt for an AI agent repeats them, so both always say the same. Text between backticks is code.
 */
const signIn = { label: 'Sign-in', text: 'Authorization code with PKCE (`S256`). Use a new `state`, `nonce` and `code_verifier` each time, once only.' };
const idToken = { label: 'ID token', text: 'Check the `RS256` signature, `iss`, `aud`, expiry and `nonce`. UserInfo must have the same `sub`.' };
const refresh = { label: 'Refresh', text: 'One at a time. Save both new tokens together and never reuse an old refresh token.' };
const errors = { label: 'Errors', text: 'Aether sends the person back with `error` and `state`. Show a clear message and a way to try again.' };
const laterChanges = { label: 'Later changes', text: 'A new return address cancels sign-ins in progress. Fewer scopes can mean signing in again.' };
const aetherSignOut = 'To sign people out of Aether too, send them to Aether’s sign-out address with `id_token_hint`, `post_logout_redirect_uri` and `state`.';
const webSignOut = { label: 'Sign-out', text: `Clear your app’s session and revoke its tokens. Clear the session even if revoking fails. ${aetherSignOut}` };

/** For a Web app, which has a server and a client secret. */
export const webRules = {
    signIn,
    codeExchange: { label: 'Code exchange', text: 'From your server, with the client ID and secret in the header or form, never in the URL.' },
    idToken,
    session: { label: 'Session', text: 'Start a new session ID after sign-in. Encrypt any tokens you keep, and never log them.' },
    refresh,
    signOut: webSignOut,
    errors,
    ownApi: { label: 'Your own API', text: 'To check an access token from any of your apps, POST it to `introspection_endpoint` with this app’s client ID and secret. It answers `active`, `sub`, `client_id` and `scope`.' },
    laterChanges,
};

/** For a Browser app, where everything is public. */
export const browserRules = {
    signIn,
    codeExchange: { label: 'Code exchange', text: 'From the browser with `client_id` only: no secret, no cookies. Then remove the code from the address bar.' },
    idToken,
    ownApi: { label: 'Your own API', text: 'It must check the access token itself. Never trust what the browser says about who is signed in.' },
    refresh,
    signOut: webSignOut,
    errors,
    laterChanges,
};

/** For an app installed on a phone or computer. */
export const mobileRules = {
    returnAddress: { label: 'Return address', text: 'On a phone, an exact `https://` link. On a computer, `http://127.0.0.1` or `http://[::1]` with your exact path and any free port. `localhost` and custom schemes such as `myapp://` do not work.' },
    signIn,
    codeExchange: { label: 'Code exchange', text: 'From the app with `client_id` only, without a secret.' },
    idToken,
    ownApi: { label: 'Your own API', text: 'It must check the access token itself. Never trust what the app says about who is signed in.' },
    refresh,
    signOut: { label: 'Sign-out', text: 'Revoke the tokens and clear them from the device, even if revoking fails. To sign people out of Aether too, open Aether’s sign-out address in the browser.' },
    errors,
    laterChanges,
};

/** For a service that calls an API by itself. */
export const machineRules = {
    getToken: { label: 'Get a token', text: 'POST a form to the token address with `grant_type=client_credentials`, `client_id`, `client_secret` and `scope`.' },
    callApi: { label: 'Call the API', text: 'Send `Authorization: Bearer YOUR_ACCESS_TOKEN` over HTTPS.' },
    expiry: { label: 'When it expires', text: 'Ask for a new token. There is no refresh token or ID token, because nobody signs in.' },
    revoke: { label: 'Revoke a token', text: 'POST a form to the revoke address with `client_id`, `client_secret` and `token`.' },
    laterChanges: { label: 'Later changes', text: 'After a new secret, the old one works for 24 hours, unless you stop it at once. Suspension, deletion and stopping a secret end all current tokens right away.' },
};

export function rulesFor(application) {
    if (application.machine) {
        return machineRules;
    }

    if (application.mobile) {
        return mobileRules;
    }

    return application.confidential ? webRules : browserRules;
}

/** A rule as one line of plain text. */
export const asLine = ({ label, text }) => `${label}: ${text.replaceAll('`', '')}`;
