# 3RG POS System

Simpleng, user-friendly, web-based **Point of Sale (POS) & Inventory System** gamit ang **PHP, MySQL, at Vanilla JavaScript** (walang heavy frameworks — mabilis at madaling i-deploy sa XAMPP o anumang PHP/MySQL web hosting).

## Mga Pangunahing Features

1. **Core POS & Cashiering**
   - **Multi-Unit Pricing (Tingi vs. Bultuhan)**: Per piece, pack, box, ream, roll na automatic nagpapalit ng presyo at stock conversion.
   - **Service & Custom Item Billing**: Non-inventory services (photocopy, printing, lamination, bookbinding) at on-the-fly custom items.
   - **Multiple Payment Methods**: Cash (with quick cash buttons & sukli), GCash, Maya, Bank Transfer, Credit/Debit Card, at Charge/Utang (Accounts Receivable) na may credit limit check.
   - **Discounts & PH VAT**: Senior Citizen / PWD (VAT-exempt + 20%), % Bulk discount, Fixed amount discount.
   - **Controlled Returns, Exchanges & Voids**: Nangangailangan ng **Manager / Admin PIN** approval; automatic restock at exchange store credit.
   - **Receipts & Sales Invoice**: Printable **58mm & 80mm thermal receipt** + **A4 Sales Invoice** (with customer TIN & address para sa schools/offices liquidation).

2. **Inventory & Stock Management**
   - **UOM Conversion**: Hal. stock-in ng `1 Box` ng bond paper = automatic `+2,500 sheets` / `5 reams` sa inventory.
   - **Low-Stock Alerts**: Live alerts sa topbar, dashboard, at pagkatapos ng benta.
   - **Purchase Orders (PO) & Stock-In / Receiving**: Log ng supplier deliveries, DR#, supplier cost (weighted average cost update), at auto-receive mula sa PO.
   - **Stock Adjustment & Spoilage**: Damaged, nabasa, expired/natuyo, internal use, lost, at count correction (+/-).
   - **Batch & Expiration Tracking**: FEFO (First-Expiry, First-Out) deduction at expiring-soon warnings.

3. **Reporting, Analytics & RBAC**
   - **Daily Z-Reading & Shift X-Reading**: Cashier cash drawer accountability (opening cash, expected cash, actual cash count with denomination counter, over/short variance).
   - **Sales & Profit Reports**: Daily/Weekly/Monthly revenue, COGS, Gross Profit, at Gross Profit Margin %.
   - **Fast-Moving vs. Slow-Moving Items**: Top sellers at slow-moving stocks na may tied-up capital.
   - **Multi-Device / Live Dashboard**: Auto-refresh every 30s at sabay-sabay na cashier terminals.
   - **Role-Based Access Control (RBAC)**: Admin/Owner, Store Manager, Cashier, Inventory Clerk (hindi nakikita ng regular cashier ang puhunan/cost price at profit).
   - **Activity Logs**: Audit trail ng voids, returns, stock adjustments, price edits, at logins.

## Setup Instructions (XAMPP / Local or Web Host)

1. Siguraduhing naka-start ang **MySQL** (at Apache kung sa XAMPP `htdocs`).
2. I-edit ang `config.php` kung iba ang MySQL host, user, o password.
3. Dalawang paraan para i-setup ang database (`3rg_pos`):
   - **Option A (Recommended)**: Buksan sa browser ang `install.php` (hal. `http://localhost/3RG/install.php`), ilagay ang iyong Store Name, Admin credentials, at Manager PIN, tapos i-click ang **Install Clean Database**.
   - **Option B (phpMyAdmin)**: I-import ang `sql/3rg_pos.sql` sa phpMyAdmin.
4. Walang hardcoded o dummy products/customers/suppliers — magsimula sa pag-add ng iyong totoong Categories, Products, Suppliers, at Customers.
5. I-delete o i-rename ang `install.php` pagkatapos mag-install.
