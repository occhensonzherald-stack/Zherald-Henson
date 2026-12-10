# QUADRO HUB — Defense Preparation Guide

## 1. System overview

QUADRO HUB is a Car Wash Management System that organizes customer accommodation, vehicle and service records, washing assignments, payment collection, receipts, remittances, and management reports. It uses PHP OOP for application logic and MySQL/MariaDB for persistent records.

## 2. Main user roles

**Administrator** manages users, services, settings, customers, reports, activity logs, remittance verification, assignment oversight, and system configuration.

**Staff** accommodates customers, creates transactions, selects services, records vehicle/plate details, performs washing, and updates washing progress. The system automatically assigns the authenticated Staff account as the initial washer.

**Cashier** receives payment for transactions submitted by Staff, records payment methods and references, issues receipts, reviews payment history, and submits permitted remittances. Cashier cannot create washing transactions or control washer assignment/progress.

## 3. Main transaction workflow

1. Staff signs in and opens New Transaction.
2. Staff selects or enters the customer and vehicle, chooses the washing services, and reviews the price calculated by the server.
3. Staff submits the transaction. The server records the authenticated user as creator and accommodating staff, and automatically sets that user as original and current washer.
4. The assigned Staff member updates the washing status: Pending/Waiting → Processing/In Progress → Completed.
5. If necessary, the assigned Staff member or Admin transfers the job to another active Staff account. The original washer is preserved and each transfer is saved in the history table.
6. Cashier opens the payment queue, receives the customer's payment, records the method/details, and generates a receipt.
7. When the job is completed and the ledger is fully paid, the transaction becomes eligible for vehicle release under the existing release rules.
8. Admin reviews staff washing performance separately from cashier collection performance.

## 4. OOP concepts present in the project

- **Classes and objects:** controllers, services, models, and helpers represent application responsibilities.
- **Encapsulation:** model properties are protected/private and accessed through methods.
- **Inheritance:** `Admin`, `Cashier`, and `Staff` extend the abstract `User` model.
- **Polymorphism:** each role implements its own permissions and home path through overridden methods.
- **Abstract class/methods:** `User` defines a common contract for all user roles.
- **Constructors:** objects receive database rows or service dependencies when created.
- **Access modifiers:** `private`, `protected`, and `public` control access to methods and properties.
- **Reusable methods/services:** transaction, payment, reporting, and validation rules are centralized rather than duplicated in views.

## 5. Database concepts

The system uses relational tables for users, customers, vehicles, transactions, transaction vehicles/items, services, payments, remittances, releases, activity logs, and washing assignment history. Foreign keys connect related records. Transaction item and vehicle snapshots preserve the information used at the time of sale even if master data changes later.

Important identity fields:

- `accommodated_by_id`: Staff member who handled the customer.
- `staff_id`: user who created the transaction.
- `original_assigned_staff_id`: initial washer.
- `assigned_staff_id`: current washer.
- `payments.cashier_id`: cashier who handled a verified payment.

## 6. Suggested defense explanation

"Our system separates the washing workflow from the payment workflow. Staff handles the customer and creates the washing transaction. The system automatically assigns the logged-in Staff account as the washer, so the staff member does not need to select their own name manually. If the job needs to be transferred, the system records the original washer, new washer, person who transferred it, and date and time. The Cashier only handles payment and receipt processing. This separation makes staff performance and cashier collections more accurate and prevents one role from performing another role's restricted actions."

## 7. Likely panel questions

**Why is the washer assigned automatically?**

Because the Staff member who accommodates and creates the transaction is the default person responsible for washing. The system uses the authenticated account ID, not a typed name.

**What if another staff member needs to wash the vehicle?**

An authorized transfer changes the current assigned washer while preserving the original assignment and adding a history record.

**Can Cashier assign a washer?**

No. Cashier is restricted to payment processing, receipts, payment history, and permitted remittance operations. Backend role checks also enforce the restriction.

**How do you prevent Staff from changing another Staff member's job?**

The service checks that the logged-in Staff account matches the transaction's current `assigned_staff_id` before accepting a washing-status update or transfer.

**How are staff and cashier performance measured?**

Staff performance is based on washing assignment and completion data. Cashier performance is based on verified payments recorded under the cashier's user ID.

**Does the migration delete existing data?**

No. The upgrade is additive, uses existence checks, and backfills missing attribution using the best available legacy creator field. A database backup is still required before upgrading.

## 8. Demonstration order

1. Admin creates Staff and Cashier accounts and configures services.
2. Staff creates a customer/vehicle transaction and demonstrates automatic washer assignment.
3. Staff updates the washing status.
4. Demonstrate an authorized assignment transfer and the assignment history.
5. Cashier processes a payment and prints the receipt.
6. Admin opens Staff and Cashier reports to demonstrate separate performance measurements.
7. Show activity logs and the database tables supporting assignment history and payments.

Do not claim the system has passed a live database/browser test until the XAMPP acceptance tests in `docs/reports/TESTING_REPORT.md` have actually been completed.
