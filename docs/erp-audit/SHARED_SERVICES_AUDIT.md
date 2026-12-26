# Shared ERP Services Audit

| Shared capability | Status | Evidence |
|---|---|---|
| Tenant isolation | PARTIALLY COMPLETE | `TenantContextService`, tenant membership middleware |
| Permission engine | PARTIALLY COMPLETE | dynamic permission/role/override services |
| Shop-scoped permissions | PARTIALLY COMPLETE | tables/migration/services exist, migration unapplied |
| Warehouse access | PARTIALLY COMPLETE | access tables, location service and UI |
| Company context | PARTIALLY COMPLETE | tenant company relationships and legacy fallback |
| Branch switching | PARTIALLY COMPLETE | session context and access validation |
| Document numbering | NOT STARTED | no numbering service found |
| Audit logging | COMPLETE | append-only model and `AuditService` |
| Notification system | PARTIALLY COMPLETE | Laravel notification infrastructure and password/session UI |
| Approval engine | NOT STARTED | no workflow or approval tables/controllers |
| File/document management | PARTIALLY COMPLETE | CRM document metadata and local upload, no download route |
| PDF generation | NOT STARTED | no PDF package/use found |
| Excel/CSV import/export | NOT STARTED | no data export implementation |
| Global search | PARTIALLY COMPLETE | local controller search filters only |
| Dashboard framework | PARTIALLY COMPLETE | Blade layout/cards and tenant/CRM/platform dashboards |
| Backup/recovery | NOT STARTED | no application backup workflow |
| API integration framework | NOT STARTED | routes are web-only; no API module found |
| Subscription/billing architecture | NOT STARTED | platform permission catalogue only |
| Multi-currency | PARTIALLY COMPLETE | company/customers carry currency codes, no currency engine |
| Localization | PARTIALLY COMPLETE | Laravel locale configuration and basic English UI |
| Permission caches | NOT STARTED | no caching or invalidation framework |

## Audit observations

- `AuditService` redacts password, token and secret key names.
- The notification class is queueable and mail-oriented but manual invitation creation does not dispatch it.
- PDF/CSV/Excel export is absent from CRM reports despite UI requirements.
- No repository layer exists; controllers/services use Eloquent and query builders directly.
- No formal API resource or controller layer was found.
