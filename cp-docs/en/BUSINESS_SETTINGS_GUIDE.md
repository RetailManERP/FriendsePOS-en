# Business Settings — Complete Guide

The **Business Settings** page is the control centre for your entire {application_name} system. This guide walks through every tab and every option, explaining what it does and when you should change it.

---

## What You'll Learn

- How to access and update settings
- What every setting does (in plain language)
- Best practices for each configuration area

---

## How to Access Business Settings

1. Go to **Settings → Business Settings** from the left sidebar.
2. You'll see multiple tabs across the top — click any tab to jump to that section.
3. After making changes, click **Update Settings** at the bottom to save.

📸 *[Screenshot: The Business Settings page showing the tab navigation]*

> ⚠️ **Important:** Only users with Settings permissions can access this page.

---

## Tab 1: Business

Your core business information.

| Setting | What It Does |
|---|---|
| **Business Name** | Your company or shop name — appears on invoices and receipts |
| **Start Date** | When your business started using {application_name} |
| **Logo** | Upload your business logo — shown on invoices and the login page |
| **Currency** | Your main business currency (e.g., USD, GBP, PKR) |
| **Currency Symbol Placement** | Show the currency symbol before (£100) or after (100£) the amount |
| **Default Profit Percent** | Automatically calculates selling price from purchase price |
| **Financial Year Start Month** | Which month your financial year begins (for reports) |
| **Accounting Method** | **FIFO** (First In First Out) or **LIFO** (Last In First Out) |
| **Transaction Edit Days** | How many days after creation a transaction can be edited |
| **Date Format** | How dates appear throughout the system (e.g., DD/MM/YYYY) |
| **Time Format** | 12-hour or 24-hour clock |
| **Time Zone** | Your business time zone. Search by city or time zone name to find it quickly. |
| **Currency Precision** | Number of decimal places for money (usually 2) |
| **Quantity Precision** | Number of decimal places for quantities (usually 2) |
| **Discount Precision** | Number of decimal places for discounts |

📸 *[Screenshot: The Business tab with key fields highlighted]*

---

## Tab 2: Tax

Tax configuration for your business.

| Setting | What It Does |
|---|---|
| **Tax 1 Name & Number** | Your primary tax label and registration number (e.g., VAT, GST) |
| **Tax 2 Name & Number** | A second tax label if needed |
| **Default Sales Tax** | Tax rate automatically applied to new sales |
| **Default Purchase Tax** | Tax rate automatically applied to new purchases |

📸 *[Screenshot: The Tax settings tab]*

> 💡 **Tip:** Set up your tax rates first under **Settings → Tax Rates**, then select them here as defaults.

---

## Tab 3: Product

Controls how products behave in the system.

| Setting | What It Does | Default |
|---|---|---|
| **SKU Prefix** | Text added before auto-generated product codes | Empty |
| **Default Unit** | The unit selected by default for new products | Pieces |
| **Enable Sub-Units** | Allow units like "Box of 12" | Off |
| **Enable Secondary Unit** | Track products in a second unit of measurement | Off |
| **Enable Product Expiry** | Track expiry dates on products | Off |
| **Expiry Type** | How to enter expiry (date or manufacturing + period) | Date |
| **On Product Expiry** | What happens when a product expires (keep selling or stop) | Keep Selling |
| **Stop Selling Before (days)** | Block sales this many days before expiry | 0 |
| **Enable Categories** | Show product categories | On |
| **Enable Sub-Categories** | Allow categories within categories | Off |
| **Enable Brands** | Show product brands | On |
| **Enable Warranty** | Track warranty information per product | Off |
| **Enable Lot Numbers** | Track batch/lot numbers | Off |
| **Enable Generic Names** | For pharmacies — track generic drug names | Off |
| **Enable Potency** | For pharmacies — track medicine potency | Off |
| **Enable Drug Classes** | For pharmacies — classify medicines | Off |

📸 *[Screenshot: The Product settings tab]*

---

## Tab 4: Contact

### Enable invoice discounts for a location

Select the business location, check **Enable Ledger Discount 3** and save. The default label is **Invoice Discount**. A custom label changes the wording on the contact ledger. With **Calculate Discount on New Cost** enabled, each new discount uses the amount left after earlier Ledger Discount 3 discounts on the same lines.

**Recalculate Ledger Discount 3** reviews supplier allocations only. Use the saved settings for the intended location. See the Contacts guide for preview, confirmation and reindexing.

Settings related to customers and suppliers.

| Setting | What It Does |
|---|---|
| **Contact ID Settings** | How contact ID numbers are generated |
| **Default Credit Limit** | Maximum credit allowed for new customers |
| **Default Pay Term** | Payment terms for new contacts |

📸 *[Screenshot: The Contact settings tab]*

---

## Tab 5: Sale

### Enable held discounts and the report

1. Sign in with **Access business settings** and open **Settings → Business Settings**.
2. Under **Location-based Settings**, choose the **Business Location** if the selector appears.
3. Open **Sale**. If only POS sales are enabled, open **POS** instead.
4. Tick **Enable Held Discounts and Report** and click **Update Settings**. The checkbox starts unchecked for every location. Repeat for each location whose sales should count.
5. With **Add/Edit/Delete Discount**, open **Sales → Held Discounts** (or **POS → Held Discounts** for POS-only businesses). With **View Discounts Report**, open **Reports → Sales Reports → Held Discount Report**.

Discount schedules are shared across the business. Both report tabs count sales only from enabled locations you can view. To exclude a location, clear the checkbox and click **Update Settings**. When you have no enabled location for a page, its menu entry disappears and direct links are blocked. Saved schedules, invoices and regular discounts stay unchanged.

### Start a commission agent dropdown at None

1. Open **Business Settings**, select the business location and go to **Sale**.
2. Under **Commission Agent** or **Commission Agent 2**, choose **Select from user's list** or **Select from commission agent's list**.
3. Tick **Default None** independently for either or both fields. Click **Update Settings**.
4. Open a new POS bill, direct sale, quotation or sales order for that location. Each checked dropdown starts at **None**, even when a personal default exists. Clear the checkbox and save to restore the usual default.

For direct sale returns, also tick **Enable Direct Sale Return** and click **Update Settings**. In **Sale Returns List → Add**, choose **Business Location** before selecting agents. Each checked dropdown starts at **None** for that location.

Sell Edit, POS edit and direct sale return edits use the location saved on the transaction. For each checked dropdown, an unassigned field shows **None** and an assigned field keeps the saved agent.

**Logged in user** assigns the operator automatically and has no dropdown. **Disable** hides the field. If an agent is required, users must be able to select one before saving. Avoid combining a required, read-only agent with **Default None**.

### Round the final amount

1. Choose the location and open the **Sales** tab. In **Amount rounding method**, select **None**, **Nearest**, **Up** or **Down**.
2. Choose **0.05**, **0.10**, **0.25**, **0.50**, **1.00**, **10** or **100** as the increment. **None** leaves the amount unchanged regardless of this selection.
3. Save and check a new sale at that location. Rounding applies after discounts, tax and shipping. Changing the location loads its own rule.

For a bill of 12.30 with a 0.50 increment, **Nearest** and **Up** give 12.50 with a +0.20 adjustment. **Down** gives 12.00 with a −0.30 adjustment. An exact multiple such as 12.50 stays unchanged.

Controls how sales work.

| Setting | What It Does | Default |
|---|---|---|
| **Default Sale Status** | Whether new sales start as Final or Draft | Final |
| **Sell Create Default Date** | Choose **None** to use the current time in the business time zone, or **Tomorrow at the same time**. This affects only the Sell Create page. | None |
| **Sell Price Tax** | Are your selling prices inclusive or exclusive of tax? | Exclusive |
| **Sales Item Addition Method** | How products are added to a sale (add row or increase qty) | Add Row |
| **Allow Currency Change** | Let users make sales in different currencies | Off |
| **Enable Sales Orders** | Show the Sales Orders feature | Off |
| **Enable Quotations** | Show the Quotations feature | Off |
| **Enable Shipping Details** | Show shipping fields on sales | Off |
| **Commission Agent** | How commission agents are selected | Disabled |
| **Pay Term Required** | Force users to enter payment terms on sales | Off |
| **Min Sale Price (MSP)** | Prevent selling below the minimum price | Off |
| **Allow Overselling** | Allow selling products with zero stock | On |

📸 *[Screenshot: The Sale settings tab]*

### Configure Dojo for each location

In **Business Settings → Sale**, select a location and save that location's **Dojo API Key**. Then edit the same branch under **Business Locations**, click **Get Dojo Terminals**, and save its terminal. Repeat for each branch that takes Dojo payments. In POS, select the branch to use its configured account and see the **Dojo Pay** button.

---

## Tab 6: POS Sale

For **Big Buttons**, use **Force Enter Customer on Each Sale** to require a fresh selection. Set **Draft Custom Label** beside **Disable Draft** to rename the action. Clear the label to restore **Draft**. Check **Is Tax Inclusive on POS?** at each location where product tax type **None** should follow inclusive pricing.

Settings specific to the POS (Point of Sale) screen.

| Setting | What It Does | Default |
|---|---|---|
| **POS Interface** | Screen layout — Simple, Product Suggestion, or Quick Buttons | Simple |
| **Auto-Focus on Search Bar** | Automatically put the cursor in the search bar | On |
| **Tax Inclusive POS** | Whether POS prices include tax | Off |
| **Enable Transaction Date on POS** | Show date field on POS screen | Off |
| **Require Customer Always** | Make customer selection mandatory for every sale | Off |
| **Show Pricing on Suggestions** | Display prices on the product suggestion grid | On |
| **Service Staff Required** | Make service staff selection mandatory | Off |
| **Show Change/Return Modal** | Show change amount after cash payment | On |
| **Keyboard Shortcuts** | Customise shortcut keys for POS actions | Default |

📸 *[Screenshot: The POS Sale settings tab]*

---

## Tab 7: Payment

Payment method configuration and settings.

📸 *[Screenshot: The Payment settings tab]*

---

## Tab 8: Purchases

Settings for purchasing operations.

| Setting | What It Does |
|---|---|
| **Allow Currency Change** | Make purchases in different currencies |
| **Enable Purchase Orders** | Show the Purchase Orders feature |
| **Enable Purchase Requisitions** | Show the Purchase Requisitions feature |

📸 *[Screenshot: The Purchases settings tab]*

---

## Tab 9: Expenses

Expense tracking settings.

📸 *[Screenshot: The Expenses settings tab]*

---

## Tab 10: Dashboard

Control what appears on the home dashboard.

| Setting | What It Does |
|---|---|
| **Dashboard Sections** | Choose which sections to show/hide |
| **Default Date Range** | The time period shown when Dashboard loads |

📸 *[Screenshot: The Dashboard settings tab]*

---

## Tab 11: System

General system behaviour settings.

| Setting | What It Does | Default |
|---|---|---|
| **Default Table Page Entries** | How many rows to show per page in lists/tables | 25 |
| **Enable Tooltip** | Show helpful popup tips when hovering over icons | On |
| **Enable Urdu Typing** | Allow Urdu language input in text fields | Off |

📸 *[Screenshot: The System settings tab]*

---

## Tab 12: Date Range

Set the default date range for different parts of the system.

This lets you control what time period is shown by default when a user opens:
- Dashboard, Reports, Sales, Purchases, Expenses, and more

For each section, choose from: Today, This Week, This Month, This Quarter, This Year, etc.

📸 *[Screenshot: The Date Range settings tab]*

---

## Tab 13: Prefixes

Customise the reference number prefixes for all transaction types.

| Transaction | Example Prefix | Result |
|---|---|---|
| Sale | INV | INV-0001 |
| Purchase | PUR | PUR-0001 |
| Expense | EXP | EXP-0001 |
| Stock Transfer | ST | ST-0001 |
| Customer Payment | RV | RV-0001 |
| Supplier Payment | PV | PV-0001 |
| Sales Order | SO | SO-0001 |
| Quotation | QT | QT-0001 |

📸 *[Screenshot: The Prefixes settings tab with all prefix fields]*

> 💡 **Tip:** Set meaningful prefixes that match your existing numbering system. This makes it easier to identify transaction types at a glance.

---

## Tab 14: Email Settings

Configure how {application_name} sends emails (invoices, notifications, etc.).

| Setting | What It Does |
|---|---|
| **Mail Driver** | How emails are sent (SMTP, Sendmail, etc.) |
| **Host** | Your email server address |
| **Port** | The email server port (usually 587 or 465) |
| **Username** | Your email login |
| **Password** | Your email password |
| **Encryption** | Security type (TLS or SSL) |
| **From Address** | The email address that appears as the sender |
| **From Name** | The name that appears as the sender |

Click **Send Test Email** to verify your settings are working.

📸 *[Screenshot: The Email settings tab with the test button]*

---

## Tab 15: SMS Settings

Set up SMS (text message) notifications.

| Setting | What It Does |
|---|---|
| **SMS Gateway URL** | The web address of your SMS service provider |
| **Parameters** | Key-value pairs required by your SMS provider |
| **Send To Parameter** | Which parameter carries the phone number |
| **Message Parameter** | Which parameter carries the message text |
| **Request Method** | GET or POST |

You can also configure **Zekli SMS** integration with separate username/password fields.

Click **Send Test SMS** to verify your settings.

📸 *[Screenshot: The SMS settings tab]*

---

## Tab 16: Reward Points

Set up a loyalty programme for your customers.

| Setting | What It Does | Default |
|---|---|---|
| **Enable Reward Points** | Turn the loyalty system on or off | Off |
| **Reward Point Name** | What to call your points (e.g., "Stars", "Points") | Points |
| **Amount Per Unit RP** | How much a customer spends to earn 1 point | 1 |
| **Min Order Total** | Minimum sale amount to earn points | 0 |
| **Max RP Per Order** | Maximum points earnable in one transaction | Unlimited |
| **Redeem Amount Per Unit RP** | How much each point is worth when redeemed | 1 |
| **Min/Max Redeem Points** | Limits on how many points can be redeemed at once | None |
| **Expiry Period** | How long points last before expiring | Never |

📸 *[Screenshot: The Reward Points settings tab]*

---

## Tab 17: Modules

Enable or disable major features of {application_name}.

| Module | What It Does |
|---|---|
| **POS Sale** | The point-of-sale screen for quick sales |
| **Add Sale** | Direct sale/invoice creation |
| **Products** | Product management features |
| **Purchases** | Purchase and supplier management |
| **Stock Adjustment** | Stock level corrections |
| **Stock Transfers** | Move stock between locations |
| **Expenses** | Expense tracking |
| **Reports** | Business reports |
| **Accounts** | Payment account management |
| **Tables** | Restaurant table management |
| **Quick Menu** | Quick menu/order board |
| **Kitchen** | Kitchen display screen |
| **Service Staff** | Service staff assignment |
| **Booking** | Table/appointment bookings |
| **Subscription** | Recurring invoice management |
| **Notification Templates** | Email/SMS notification setup |

Toggle each module on or off. Disabled modules won't appear in the sidebar.

📸 *[Screenshot: The Modules tab with toggle switches]*

> 💡 **Tip:** Disable modules you don't use to keep the sidebar clean and simple for your staff.

---

## Tab 18: Custom Labels

Rename default field labels throughout the system to match your business terminology.

For example:
- Rename "Brand" to "Manufacturer"
- Rename "Category" to "Department"
- Change custom field labels to track industry-specific info

📸 *[Screenshot: The Custom Labels settings tab]*

---

## Other Settings Pages

### Business Locations

Go to **Settings → Business Locations** to manage your physical locations (shops, warehouses, etc.).

In a location's **Documents & Note** tab, open the document and click its PDF filename to preview the attachment in a new browser tab.

### Invoice Settings

Go to **Settings → Invoice Settings** to configure invoice numbering schemes and layouts.

Under **Invoice Layouts**, open a **Classic for Sale** layout or one of its Classic v2–v8 variants. In **Product details to be shown**, enable **Show Tax Group Columns Separately** and save. The group taxes, such as **GST 18%** and **Further Tax**, print in separate columns before the line totals at the far right. Clear the setting to use the layout’s configured tax columns.

### Barcode Settings

Go to **Settings → Barcode Settings** to configure how barcode labels are printed.

### Tax Rates

Go to **Settings → Tax Rates** to create and manage tax rates.

### AI Assistance (OpenAI)

AI Assistance is included and requires no selection in **Superadmin → Subscription Packages**. Business administrators and users with Business Settings access can open **Settings → AI Assistance (OpenAI)** to configure their business's OpenAI account. On installations with an encoded license, the license must include AI Assistance.

### Receipt Printers

Go to **Settings → Receipt Printers** to set up thermal or network printers.

### Renew your business subscription

When an expired-subscription notice appears, click **Subscribe**. Sign in on your business's site if prompted, then choose an available package on the **Subscription** page. Use an account with access to package subscriptions.

---

## Common Questions

**Q: I changed a setting but it doesn't seem to work. What should I do?**
A: Make sure you clicked **Update Settings** at the bottom of the page. Some settings may also require you to refresh the page or log out and back in.

**Q: Will changing settings affect my past transactions?**
A: No. Settings only affect new transactions created after the change. Past records stay as they were.

**Q: Can different locations have different settings?**
A: Yes! Many POS and sale settings can be configured per location under **Settings → Business Locations → [Location] → Settings**.

---

## Tips & Best Practices

- 📌 Review **all settings** when you first set up the system — getting them right from the start saves time later
- 📌 Disable unused **modules** to keep the interface clean
- 📌 Set meaningful **prefixes** for all transaction types
- 📌 Test your **email** and **SMS** settings before relying on them
- 📌 Keep your **financial year start** month accurate for correct reports
