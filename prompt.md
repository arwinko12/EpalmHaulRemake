# PROJECT: ePalmHaul – Palm Harvest Hauling and Logistics Management System

Act as a professional PHP Web Developer and System Analyst. Build a complete, functional, responsive web-based system named **ePalmHaul** based on the following requirements.

## 1. Technology Stack

- PHP 8+ (Object-Oriented Programming)
- MySQL database
- MySQLi prepared statements
- HTML5, CSS3, JavaScript
- jQuery and AJAX for CRUD operations
- Bootstrap 4.6.2
- AdminLTE 3.2
- SweetAlert2 for notifications and confirmations
- DataTables for searchable, sortable, and paginated tables
- PHP sessions for authentication

Do not use Laravel, React, Vue, or Angular.

## 2. User Roles and Modules

**ADMIN**

- Dashboard with operational statistics.
- Manage users (Admin, Farmer, Driver, Weighbridge Operator).
- Manage farmer and farm records.
- Approve and reject hauling requests.
- Automatically generate harvest schedules.
- Assign available drivers and trucks.
- Detect scheduling conflicts.
- Manage driver and truck availability.
- Monitor hauling and delivery operations.
- View scale tickets and payment computations.
- Manage notifications.
- Generate operational reports.

**FARMER**

- Dashboard.
- Manage profile and farm information.
- Submit hauling requests.
- View request status.
- View assigned harvest schedules.
- View assigned driver and truck information.
- Track delivery progress.
- View next harvest date based on the 20-day harvest cycle.
- View scale tickets, delivery records, deductions, and net payable amount.

**DRIVER**

- Dashboard.
- View assigned hauling schedules.
- View farmer and farm information.
- View assigned truck and delivery instructions.
- Receive assignment notifications.
- Update delivery status:
Scheduled, In Transit, Arrived, Completed.
- View trip history.

**WEIGHBRIDGE OPERATOR**

- Dashboard.
- View scheduled deliveries.
- Record truck arrival.
- Create and manage scale tickets.
- Record gross weight and tare weight.
- Automatically calculate net weight.
- Manage FFB payment, incentives, and deductions.
- Generate final payment breakdown.
- View delivery and weighing history.

## 3. Main System Workflow

Implement this complete workflow:

1. Farmer registers and manages farm information.
2. Farmer submits a hauling request.
3. Admin receives a notification about the new request.
4. Admin reviews and approves or rejects the request.
5. Upon approval, the system determines the next harvest date using the last harvest date + 20 days.
6. The system checks available drivers and trucks.
7. Automatically assign an available driver and truck.
8. Prevent duplicate driver and truck assignments on conflicting schedules.
9. Check truck carrying capacity against estimated harvest weight.
10. Notify the farmer and assigned driver.
11. Driver views the assignment and updates delivery status.
12. Weighbridge operator records truck arrival.
13. Weighbridge operator creates the scale ticket.
14. System calculates net weight, gross payment, incentives, deductions, and final net payable.
15. Farmer receives a notification when the scale ticket is completed.
16. System updates the delivery records and next harvest cycle.

## 4. Automated Scheduling Rules

- Follow the 20-day palm harvest cycle.
- Automatically calculate the next harvest date.
- Only assign available drivers and trucks.
- Prevent driver and truck scheduling conflicts.
- Check truck carrying capacity.
- Do not assign inactive or unavailable resources.
- If no driver or truck is available, display a SweetAlert warning.
- Allow the admin to retry assignment.
- Never create duplicate schedules.
- Use database transactions to ensure assignments remain consistent.

## 5. Scale Ticket Computation

Automatically calculate:

- Net Weight = Gross Weight - Tare Weight.
- Gross Payment = Net Weight in kilograms × FFB Price per kilogram.
- Total Incentives = Loyalty Bonus + Quality Bonus.
- Total Deductions = Haulage Deduction and applicable deductions.
- Net Payable = Gross Payment + Total Incentives - Total Deductions.

Allow authorized administrators to configure applicable prices, bonuses, and deduction rates. Do not invent financial rates.

## 6. Notifications

Provide notifications for:

- New hauling requests.
- Approved or rejected requests.
- New driver and truck assignments.
- Upcoming harvest dates.
- Schedule changes.
- Scheduling conflicts.
- Delivery status updates.
- Truck arrival.
- Completed scale tickets.
- Final payment computations.

## 7. Reports

Generate:

- Farmer Information Reports.
- Hauling and Delivery Reports.
- Driver Assignment Reports.
- Scale Ticket Records.
- List of Drivers.
- List of Trucks.

Include date filters, search, and print functionality.

## 8. Security and Code Quality

- Use secure password_hash() and password_verify().
- Implement role-based access control.
- Protect all AJAX endpoints.
- Use MySQLi prepared statements.
- Validate and sanitize inputs.
- Prevent SQL injection and unauthorized access.
- Use proper session management.
- Implement reusable PHP classes and functions.
- Use database transactions for important operations.
- Include proper error handling.

## 9. Development Instructions

Before implementing anything:

1. Inspect the existing project structure and database.
2. Understand the existing code and implemented features.
3. Identify missing, incomplete, or incorrect functionality.
4. Do not unnecessarily rewrite working code.
5. Follow the existing design and coding conventions.
6. Maintain a consistent responsive dashboard for all four roles.
7. Ensure sidebar toggles, AJAX loaders, modals, and DataTables work correctly.
8. Test every CRUD operation and complete workflow.

**IMPORTANT:** Do not create UI-only or dummy features. Every button, form, modal, table, dashboard statistic, and action must work and connect to the MySQL database.

Build the system module by module, ensuring that each module works correctly before proceeding to the next. The final result must be a complete, integrated, secure, and functional ePalmHaul system.  
  
`http://localhost/epalmhaulREMAKE/`. Sign in with [admin@kpii.local](mailto:admin@kpii.local) / Admin@123.  
Sign in: `farmer1@test.local` / `Farmer@123`  
Driver (`driver1@test.local`, `driver2@test.local` / `Driver@123`)  
(`weighbridge@kpii.local` / `Weigh@123`)