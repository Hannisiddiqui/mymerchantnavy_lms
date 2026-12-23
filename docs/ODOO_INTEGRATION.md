# Odoo CRM Lead Synchronization

## Dual Storage & Reliability Pipeline
Every eligible student lead (OTP checkout, Free/₹1 Mock Test unlock, maintenance capture, and LMS login without courses) is stored **first** in the local `leads` table via `Lead::capture()`, and then synchronized to Odoo CRM (`crm.lead`) via `OdooCrmService::syncLead()`.

## Free & ₹1 Mock Test Lead Convention
- **Source**: `LMS Free Mock Test`
- **Notes / Reference**: `LMS Free Mock Test - {Student Name} - {Phone} | ...`
- **Failure Handling**: If Odoo is unreachable or returns an error, the lead stays in `leads` with `odoo_status = 'failed'` or `'pending'` and can be retried from Admin → Leads without losing any student submission.
