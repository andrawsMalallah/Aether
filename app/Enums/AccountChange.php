<?php

namespace App\Enums;

/** Changes to an account that its owner is told about by email. */
enum AccountChange: string
{
    case PasswordChanged = 'password_changed';
    case PasswordChangedAppsDisconnected = 'password_changed_apps_disconnected';
    case PasswordReset = 'password_reset';
    case TwoFactorEnabled = 'two_factor_enabled';
    case TwoFactorDisabled = 'two_factor_disabled';
    case RecoveryCodesReplaced = 'recovery_codes_replaced';
    case RecoveryCodeUsed = 'recovery_code_used';
    case EmailChanged = 'email_changed';
    case AccountSuspended = 'account_suspended';
    case AccountRestored = 'account_restored';
    case AccountDeleted = 'account_deleted';
    case AdministratorAdded = 'administrator_added';
    case AdministratorRemoved = 'administrator_removed';

    /** Done by an administrator, so the person can only ask about it. */
    public function byAdministrator(): bool
    {
        return in_array($this, [self::AccountSuspended, self::AccountRestored, self::AccountDeleted, self::AdministratorAdded, self::AdministratorRemoved], true);
    }

    public function subject(): string
    {
        return match ($this) {
            self::PasswordChanged, self::PasswordChangedAppsDisconnected => 'Your Aether password was changed',
            self::PasswordReset => 'Your Aether password was reset',
            self::TwoFactorEnabled => 'Two-factor authentication was turned on in Aether',
            self::TwoFactorDisabled => 'Two-factor authentication was turned off in Aether',
            self::RecoveryCodesReplaced => 'Your Aether recovery codes were replaced',
            self::RecoveryCodeUsed => 'An Aether recovery code was used',
            self::EmailChanged => 'Your Aether email address was changed',
            self::AccountSuspended => 'Your Aether account was suspended',
            self::AccountRestored => 'Your Aether account works again',
            self::AccountDeleted => 'Your Aether account was deleted',
            self::AdministratorAdded => 'You are now an administrator of Aether',
            self::AdministratorRemoved => 'You are no longer an administrator of Aether',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PasswordChanged => 'The password of your Aether account was changed. Your other sessions were signed out. Connected apps keep their access.',
            self::PasswordChangedAppsDisconnected => 'The password of your Aether account was changed. Your other sessions were signed out, and all your apps were disconnected.',
            self::PasswordReset => 'The password of your Aether account was reset. You were signed out everywhere, and all your apps were disconnected.',
            self::TwoFactorEnabled => 'Signing in to Aether now also needs a code from your authenticator app. Your other sessions were signed out.',
            self::TwoFactorDisabled => 'Your password alone is now enough to sign in to Aether.',
            self::RecoveryCodesReplaced => 'New recovery codes were made for your Aether account. The old ones no longer work.',
            self::RecoveryCodeUsed => 'A recovery code was used instead of a code from your authenticator app. That recovery code no longer works.',
            self::EmailChanged => 'Your Aether account now uses another email address. You can no longer sign in with this one.',
            self::AccountSuspended => 'An administrator suspended your Aether account. You cannot sign in, your apps were disconnected, and apps you registered no longer work.',
            self::AccountRestored => 'An administrator restored your Aether account. You can sign in again. Connect your apps again by signing in to them. Apps you registered work as before.',
            self::AccountDeleted => 'Aether Support deleted your account. Your profile, photo and connections to apps are erased.',
            self::AdministratorAdded => 'You can now open the administration of Aether and manage accounts and apps.',
            self::AdministratorRemoved => 'You can no longer open the administration of Aether. Your own account works as before.',
        };
    }
}
