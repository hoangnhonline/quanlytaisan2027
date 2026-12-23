<?php

namespace App\Enums;

/** Tên quyền dùng với Gate, ví dụ: Gate::authorize(Permission::ManageRates). */
enum Permission: string
{
    case ManageUsers = 'users.manage';
    case ViewAuditLogs = 'audit-logs.view';
    case ViewProperties = 'properties.view';
    case ManageProperties = 'properties.manage';
    case ViewBankAccounts = 'bank-accounts.view';
    case ManageBankAccounts = 'bank-accounts.manage';
    case DeleteDocuments = 'documents.delete';
    case ManageRates = 'rates.manage';
    case ViewRates = 'rates.view';
    case ProposeRepairs = 'repairs.propose';
    case ViewRepairs = 'repairs.view';
    case ApproveRepairs = 'repairs.approve';
    case ViewLeases = 'leases.view';
    case ManageLeases = 'leases.manage';
    case ViewTenantDocuments = 'tenant-documents.view';
    case RecordMoney = 'money.record';
    case PreparePayouts = 'payouts.prepare';
    case ApprovePayouts = 'payouts.approve';
}
