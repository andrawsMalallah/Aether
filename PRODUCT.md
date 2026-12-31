# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **People signing in.** They arrive from another application, on a phone or a computer, to sign in, create an account or approve what that application may see. They want to finish and get back.
- **Account holders.** They manage their profile, password, two-factor authentication, sessions, connected apps, data export and account deletion.
- **Developers, first-party and third-party.** They register applications, copy credentials and follow integration guides.
- **The operator.** Reviews applications and users, approves machine clients, suspends and revokes, and reads the audit log.

## Product Purpose

Aether is a single sign-on identity provider ("Sign in with Aether"): one hosted login that first-party and third-party applications integrate using OAuth 2.0 and OpenID Connect. It is a learning project today, intended for production later and built to that standard.

## Positioning

A self-contained identity provider where the person signing in can see and withdraw what each application may access, and a developer can register and connect an application without the operator's help.

## Operating Context

- Sign-in and consent are short, interruptive visits that start inside another application.
- Account settings are visited rarely, often because something is wrong (lost device, unknown session).
- Developers work from the application detail page and its integration guide, copying values into their own code.
- The operator scans lists and the audit log, and confirms destructive actions.

## Capabilities and Constraints

- Authorization code with PKCE (S256) and client credentials. Web, browser, mobile and machine clients.
- Email verification, password reset, TOTP two-factor with recovery codes.
- Application pages in Inertia and Vue; home, legal, consent and error pages in Blade. Custom CSS, no Tailwind.
- Strict Content-Security-Policy: no inline styles or scripts, assets and fonts from the same origin only.
- No new composer or npm packages without the owner's approval.
- Secrets, tokens and codes are never displayed or logged beyond the one-time secret display.

## Brand Commitments

- The name is Aether.
- Redesign requested on 2026-12-26: the current styling and logo are to be replaced completely, not refined.
- Light and dark mode. In light mode the background is white and buttons and sections use black or a very dark colour.
- Chosen direction: the "sky" theme. Navy and white, with one warm accent (sun by day, moon by night). See `guide/DESIGN.md`.
- Formal, professional and pleasing to look at, with smooth transitions.
- Works on large and small screens.
- The public home page becomes a full landing page.
- Existing voice: plain, declarative, sentence case, no exclamation marks.

## Evidence on Hand

The working features above and their integration guides. There are no customers, testimonials, usage figures, certifications or uptime claims, and none may be invented. Terms and privacy pages are placeholders.

## Product Principles

- Signing in comes first: nothing decorative may slow or distract from it.
- Say what happens before it happens, especially for consent, revocation and deletion.
- People can see and undo what they granted.
- Claim only what the product does.

## Accessibility & Inclusion

WCAG 2.1 AA: labelled fields, visible keyboard focus, sufficient contrast in both themes, usable at 320px, and reduced motion respected.
