<?php

namespace App\Enums;

enum OAuthAuditEvent: string
{
    case AccountExported = 'account.exported';
    case AccountDeletionRequested = 'account.deletion_requested';
    case AccountDeletionCancelled = 'account.deletion_cancelled';
    case AccountDeleted = 'account.deleted';
    case LoginSucceeded = 'login.success';
    case LoginFailed = 'login.failed';
    case LoginLockedOut = 'login.locked_out';
    case Logout = 'logout';
    case TwoFactorEnabled = '2fa.enabled';
    case TwoFactorDisabled = '2fa.disabled';
    case TwoFactorReplaced = '2fa.replaced';
    case TwoFactorFailed = '2fa.failed';
    case RecoveryCodesRegenerated = '2fa.recovery_codes_regenerated';
    case RecoveryCodeUsed = '2fa.recovery_code_used';
    case PasswordChanged = 'password.changed';
    case PasswordReset = 'password.reset';
    case PasswordResetRequired = 'user.password_reset_required';
    case UserSuspended = 'user.suspended';
    case UserRestored = 'user.restored';
    case UserSignedOut = 'user.signed_out';
    case UserCreated = 'user.created';
    case UserDeleted = 'user.deleted';
    case RegistrationClosed = 'registration.closed';
    case RegistrationOpened = 'registration.opened';
    case EmailChangeRequested = 'email.change_requested';
    case EmailChangeCancelled = 'email.change_cancelled';
    case EmailVerified = 'email.verified';
    case TokenIssued = 'token.issued';
    case TokenRefreshed = 'token.refreshed';
    case ClientCreated = 'client.created';
    case ClientUpdated = 'client.updated';
    case ClientSecretRegenerated = 'client.secret_regenerated';
    case ClientPublished = 'client.published';
    case MachineApproved = 'client.machine_approved';
    case MachineApiTurnedOn = 'client.api_turned_on';
    case MachineApiTurnedOff = 'client.api_turned_off';
    case ClientVerified = 'client.verified';
    case ClientVerificationRemoved = 'client.verification_removed';
    case FirstPartyAdded = 'client.first_party_added';
    case FirstPartyRemoved = 'client.first_party_removed';
    case ClientSuspended = 'client.suspended';
    case ClientTokensRevoked = 'client.tokens_revoked';
    case ClientRestored = 'client.restored';
    case ClientDeleted = 'client.deleted';
    // "restored" above is the end of a suspension.
    case ClientUndeleted = 'client.undeleted';
    case ClientErased = 'client.erased';
    case ConsentGranted = 'consent.granted';
    case ConsentRevoked = 'consent.revoked';
    case CodeReplayed = 'code.replayed';
    case RefreshReplayed = 'refresh.replayed';
    case TokenRevoked = 'token.revoked';
    case SessionRevoked = 'session.revoked';
}
