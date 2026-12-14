<?php

namespace App\Enums;

enum SecurityEventType: string
{
    case LoginSuccess = 'login_success';
    case LoginFailed = 'login_failed';
    case Logout = 'logout';
    case TwoFactorEnabled = '2fa_enabled';
    case TwoFactorDisabled = '2fa_disabled';
    case RoleAssigned = 'role_assigned';
    case RoleRevoked = 'role_revoked';

    // User lifecycle events (PRD-05)
    case UserCreated = 'user_created';
    case UserUpdated = 'user_updated';
    case UserDeactivated = 'user_deactivated';
    case UserActivated = 'user_activated';
    case UserDeleted = 'user_deleted';
    case PasswordResetSent = 'password_reset_sent';

    // Role lifecycle events (PRD-05)
    case RoleCreated = 'role_created';
    case RoleUpdated = 'role_updated';
    case RoleDeactivated = 'role_deactivated';
    case RoleActivated = 'role_activated';
    case RoleDeleted = 'role_deleted';
    case PermissionsSynced = 'permissions_synced';
    case PayrollLinkChanged = 'payroll_link_changed';
    case PayrollReceiptsViewed = 'payroll_receipts_viewed';
    case PayrollEmployeeDocumentViewed = 'payroll_employee_document_viewed';
    case PayrollReceiptListViewed = 'payroll_receipt_list_viewed';
    case PayrollReceiptViewed = 'payroll_receipt_viewed';
    case PayrollReceiptIssued = 'payroll_receipt_issued';
    case PayrollCertificateIssued = 'payroll_certificate_issued';

    public function label(): string
    {
        return match ($this) {
            self::LoginSuccess => 'Inicio de sesión',
            self::LoginFailed => 'Intento de sesión fallido',
            self::Logout => 'Cierre de sesión',
            self::TwoFactorEnabled => '2FA habilitado',
            self::TwoFactorDisabled => '2FA deshabilitado',
            self::RoleAssigned => 'Rol asignado',
            self::RoleRevoked => 'Rol revocado',
            self::RoleCreated => 'Rol creado',
            self::RoleUpdated => 'Rol actualizado',
            self::RoleDeactivated => 'Rol desactivado',
            self::RoleActivated => 'Rol activado',
            self::RoleDeleted => 'Rol eliminado',
            self::PermissionsSynced => 'Permisos sincronizados',
            self::PayrollLinkChanged => 'Cambio de vínculo de nómina',
            self::PayrollReceiptsViewed => 'Consulta previa de documento laboral',
            self::PayrollEmployeeDocumentViewed => 'Consulta de documento laboral',
            self::PayrollReceiptListViewed => 'Consulta del listado de recibos',
            self::PayrollReceiptViewed => 'Consulta de recibo de nómina',
            self::PayrollReceiptIssued => 'Emisión de comprobante de recibo',
            self::PayrollCertificateIssued => 'Emisión de constancia de trabajo',
            self::UserCreated => 'Usuario creado',
            self::UserUpdated => 'Usuario actualizado',
            self::UserDeactivated => 'Usuario desactivado',
            self::UserActivated => 'Usuario activado',
            self::UserDeleted => 'Usuario eliminado',
            self::PasswordResetSent => 'Restablecimiento enviado',
        };
    }
}
