# Managing Your Contacts (Customers & Suppliers)

**Contacts** are the people and businesses you deal with — your **customers** who buy from you, and your **suppliers** who sell to you. This guide covers everything you need to know about managing contacts in {application_name}.

---

## What You'll Learn

- How to add customers and suppliers
- How to view and edit contact details
- How to import contacts from a file
- How to manage customer groups
- How to view a contact's ledger (transaction history)
- How to record payments

---

## Understanding Contact Types

| Type | What It Means | Where You'll Find Them |
|---|---|---|
| **Customer** | Someone who buys products or services from you | **Contacts → Customers** |
| **Supplier** | Someone who sells products to you (your vendor) | **Contacts → Suppliers** |
| **Both** | A contact that acts as both a customer and a supplier (e.g. you sell to them *and* buy from them, or you exchange goods/services with them) | **Contacts → Barterer** |

> 💡 **About "Both" / Barterer:** When you save a contact with the type **Both**, the system treats them as a **Barterer** — a trading partner you both buy from and sell to. They appear in a dedicated **Contacts → Barterer** menu (in addition to being filterable as a customer or supplier in their respective lists).

---

## How to Add a New Contact

1. Go to **Contacts** from the left sidebar.
2. Click **Suppliers**, **Customers**, or **Barterer** depending on what type you want to add.
3. Click the **Add** button (+ icon) at the top right.
4. Fill in the details:

### Basic Information
   - **Contact Type** — Choose **Customer**, **Supplier**, or **Both**
     - Choosing **Both** turns this contact into a **Barterer** (a partner you trade with in both directions). The same contact will then be visible under **Contacts → Customers**, **Contacts → Suppliers**, and **Contacts → Barterer**.
     - You need both *Add Customer* and *Add Supplier* permissions to see the **Both** option.
   - **Business Name** — The company name (optional for individual customers)
   - **Name Prefix** — Mr, Mrs, Ms, etc.
   - **First Name** — The contact's first name
   - **Last Name** — The contact's last name
   - **Mobile** — Primary phone number
   - **Email** — Email address
   - **Contact ID** — A unique code (auto-generated or enter your own)

### Tax & Business Details
   - **Tax Number** — VAT/GST/NTN number (if applicable)
   - **Pay Term** — Payment terms (e.g., 30 days, 60 days)
   - **Opening Balance** — If this contact owes you (or you owe them) from before you started using {application_name}
   - **Credit Limit** — Maximum amount you'll sell to them on credit

### Address
   - **Address Line 1** — Street address
   - **Address Line 2** — Additional address info
   - **City, State, Country, Zip Code**

5. Click **Save** to create the contact.

📸 *[Screenshot: The Add Contact form with key fields highlighted]*

> 💡 **Tip:** You can add **custom fields** if you need to track extra information. Ask your administrator to set these up in Business Settings.

---

## Contact ID Auto Generator

### 1. Module Overview
The Contact ID Auto Generator creates sequential IDs with a configured prefix for new customers and suppliers.

### 2. Purpose of the Feature
It gives each new contact a consistent, recognizable ID and avoids manually tracking the next number.

### 3. User Access / Permissions
Users with **Create Customer** or **Create Supplier** permission can manage generators from **Merchants → Contact ID Auto Generate**. The selector is available on the contact creation form when at least one generator exists.

### 4. Step-by-Step Usage Instructions
1. Open **Merchants → Contact ID Auto Generate**.
2. Click **Add** and enter a prefix, number length, and starting number, then save.
3. Open **Merchants → Customers**, **Suppliers**, or **Barterer**, and choose **Add**.
4. Select the desired **Contact ID Auto Generator**. The Contact ID field displays the next available value.
5. Complete the remaining contact details and save. The selected ID is reserved for the saved contact.

### 5. Field Descriptions

| Field | Type | Description |
|---|---|---|
| Prefix | Text | Letters, numbers, hyphens, or underscores prepended to every generated ID. |
| Number Length | Number (1–12) | Number of digits reserved for the sequence; shorter values are padded with leading zeroes. |
| Next Number | Number | The next sequence number to use. It must fit within the configured number length. |
| Contact ID Auto Generator | Dropdown | Select a saved generator when creating a contact. Leave it unselected to enter an ID manually or use the existing default auto-generation. |

### 6. Business Logic / Workflow
Generators are scoped to the business. Prefixes must be unique within that business. When a generator is selected, the system checks existing Contact IDs, skips IDs already in use, and reserves the next available number when saving the contact.

### 7. Notes or Important Considerations
- The displayed Contact ID is a preview; the sequence is reserved when the contact is saved.
- If the sequence reaches its configured maximum, increase the number length or update its next number.
- Existing manual IDs and default Contact ID generation continue to work when no generator is selected.

---

## How to View and Edit Contacts

1. Go to **Contacts → Customers** (or **Suppliers**).
2. You'll see a list of all contacts with key details:
   - Name, mobile number, total purchase/sale, and balance due
3. Click the **Actions** button next to any contact.
4. Choose **Edit** to modify their details.
5. Make your changes and click **Update**.

📸 *[Screenshot: The contact list with the Actions dropdown visible]*

---

## How to View a Contact's Ledger

### View consolidated payments on the contact ledger

Open **Ledger** for a contact with a payment allocated across invoices. Select the relevant location or all locations. In **Format 2**, scroll below the invoice totals to **Contact Payment**. In **Formats 1 and 3–6**, include the payment date and find the reference in the main ledger.

Same-day allocations with the same contact payment reference and exchange rate appear as one net debit or credit. The separate payment table leaves the invoice totals unchanged.

### Print consolidated contact payments

Open Ledger for a contact with a split payment and choose Format 2. Select Print and check the Contact Payment table for one net amount per payment reference. In Formats 1 and 3–6, look for the same reference in the main ledger. The invoice totals stay unchanged.

### Save consolidated contact payments as PDF

Open Ledger for a contact with a split payment and choose Format 2. Select Export to PDF and check the Contact Payment table for one net amount per payment reference. In Formats 1 and 3–6, look for the same reference in the main ledger. The invoice totals stay unchanged.

### Export consolidated contact payments to Excel

Open Ledger for a contact with a split payment and choose Format 2. Select Export to Excel and check the Contact Payment table for one net amount per payment reference. In Formats 1 and 3–6, look for the same reference in the main ledger. The invoice totals stay unchanged.

### Email a ledger with consolidated contact payments

With email configured, open **Ledger** for a contact with a split payment. Select the date range and location covering its allocations. Choose **Send Email**, check the recipient and select **Ledger format** before sending.

In the attached PDF, look for the payment reference in the **Contact Payment** table for **Format 2** or in the main ledger for **Formats 1 and 3–6**. Same-day allocations under one contact payment reference at the same exchange rate appear as one net movement. The separate table leaves invoice dues unchanged.

### Show split contact payments as one ledger row

For a contact with a payment split across invoices, open **Ledger**, choose **Format 1** and include the payment date in the date range. Find the payment reference. The ledger combines allocations with the same configured contact payment reference, posting day and exchange rate. Opposing amounts offset each other, leaving one net debit or credit. The original invoice allocations remain available in the payment records.

### Open the ledger

The **Ledger** shows a contact's complete transaction history — every purchase, sale, payment, and outstanding balance.

1. Go to **Contacts → Customers** (or **Suppliers**).
2. Click the **Actions** button next to the contact.
3. Select **Ledger**.
4. You'll see a timeline of all transactions with this contact:
   - Sale or purchase amounts
   - Payments received or made
   - Running balance

📸 *[Screenshot: A contact's ledger showing transactions and running balance]*

You can also open the ledger directly from the top navigation. Click **Contact Ledger** beside **Payment to Supplier**, search by name or mobile, and select a customer, supplier, or barterer. The search follows your contact permissions.

### Review future payments

You need access to the contact and the payment location. This section works in all six on-screen ledger formats, including when cheque clearing is disabled.

1. Open **Merchants → Customers**, **Suppliers** or **Barterers** and choose **Actions → Ledger** for the contact.
2. Choose a **Business Location** or leave all available locations selected. Scroll to **Future Payments** at the bottom of the ledger.
3. Compare **Entered on** with **Payment Date**. The first shows when the payment was recorded. The second shows the saved **Paid on** date. Select the payment number to view the details if you have permission.
4. Tick **Hide Future Payments** to collapse the table. Clear the checkbox to show it again.

The table shows payments dated after today in the business time zone, even outside **Date Range**. Refresh on the payment date and that row drops out. The section disappears when there are no future payments. A future cheque clearance date alone does not qualify.

The table has its own total. Showing or hiding it leaves recorded payments and the running balance unchanged. The choice applies to all six ledger formats and the **Legacy** buttons. If you change it, open a new preview or generate a new file.

#### Print the ledger

1. With **Future Payments** visible for the selected location, leave **Hide Future Payments** clear to include the table. Tick it to leave the table out.
2. Select **Print** and choose **Portrait** or **Landscape**. Check the end of the preview, then select **Print A4**.

#### Save a ledger PDF

1. On the contact’s **Ledger**, clear **Hide Future Payments** to include the table or tick it to omit the table.
2. Choose **Export to pdf** or select **PDF** in a new print preview. The visible table follows the statement and includes its own total.

#### Export the ledger to Excel

1. Check the **Business Location** and the **Hide Future Payments** checkbox on the contact’s **Ledger**.
2. Select **Export to excel**. If the checkbox was clear and there were future payments, the worksheet shows their references, dates, numeric amounts and total below the ledger rows. Otherwise the worksheet ends with the ledger.

#### Email the ledger

You need email configured and access to the contact and the selected **Business Location**.

1. Review **Future Payments** on the ledger. Leave **Hide Future Payments** clear to include the table, or tick it to omit the table.
2. Select **Send Email**. The dialog uses the checkbox setting from when you opened it. To change your choice, select **Close**, change the checkbox and reopen **Send Email**.
3. **Ledger format** starts with the layout you are viewing. Keep it or choose **Format 1** through **Format 6** for this attachment. This leaves the on-screen layout and saved default unchanged.
4. Verify the **To** address and message, then select **Send**.

The email includes one **ledger.pdf** in the selected format. Formats 3 and 4 use landscape pages for their wider tables. All six formats include the **Future Payments** table once at the end if the checkbox is clear and there are future payments. The table has its own total and leaves the balance in the message unchanged.

#### Include Clearing Details in an emailed ledger

The selected location must use **Posting Date** or **Clearance Date** under **Business Settings → Payment → Cheque Posting in Contact Ledger**. With **Issue Date**, the separate clearing table is omitted.

1. Open **Actions → Ledger** for the contact and check **Business Location**.
2. In Formats 1, 5 and 6, set **Hide Clearing Details** on the ledger before opening **Send Email**. In Formats 2, 3 and 4, open **Send Email** and set it in the dialog.
3. Leave the checkbox clear to include pending cheques. Tick it to omit the table. Set **Hide Future Payments** separately on the ledger.
4. Choose any **Ledger format** from 1 through 6, verify the recipient and select **Send**.

When included, **Clearing Details** shows pending cheques for the contact at the permitted locations, with payment and transaction references, cheque numbers, dates, amounts, status and a separate total. It appears before **Future Payments** when both tables are included. If there are no pending cheques, the clearing table is omitted. Neither checkbox changes the ledger balance or clears a cheque.

### Reconcile cancelled invoices

An FBR digital invoice marked **Invoice Canceled** remains available for reference in **Sales List**. Its amount and related payments are excluded from customer balances and **Total Sale Due**. Ledger calculations exclude cancellations both before the selected dates and within them. Refresh the payment selection if an invoice was cancelled while the collection form was open.

### Apply Ledger Discount 3

1. Select the location in **Business Settings → Contact**, enable **Ledger Discount 3** and save. Check the configured label if **Add Invoice Discount** has a different name.
2. Open the contact’s **Ledger** and select the discount action. For a contact who buys and supplies, choose **Supplier purchases** or **Customer sales**.
3. Choose the location, load invoices and check the selected rows. Enter the discount percentage or amount and verify the total. If the invoices have changed, reload them before submitting.

**Supplier purchases.** The discount reduces the cost assigned to eligible purchase lines. Choose **Submit and Reindex** to rebuild the affected product costs, or submit and reindex later. Check that the correct invoices remain listed when editing. If a discount already has payments against it, replacement or deletion is blocked.

**Customer sales.** Select finalized sales. Returned and free units are excluded. The calculation uses line values after line discounts and before tax and invoice-wide discounts. Saving credits the customer and reduces margin on the original sale dates immediately. A later stock reindex preserves the customer discount. A linked discount blocks deletion of the sale or affected lines and changes to the customer or sale status. Review the linked credit before making a correction.

### Review existing supplier allocations

1. Open **Business Settings → Contact → Recalculate Ledger Discount 3** for the intended location. Check the location and the preview counts. No changes occur during preview.
2. If **0 to correct** appears, review any skipped items and close the window. No correction is needed for unchanged entries. If inputs changed, use **Refresh preview**.
3. Review the proposed allocations. Choose **Automatically reindex affected products at this location** or plan a manual stock reindex. Check the confirmation box and click **Apply corrections**.
4. Keep the page open during automatic reindexing. If interrupted, use **Resume reindex** when offered. Verify **Profit / Loss** for the affected sale dates.

This maintenance action preserves supplier payments, discount totals and recorded percentages. It updates purchase cost allocations only.

### Save Ledger Column Preferences

1. Open **User Profile → Indexes Column Visibility → Contact Ledger**.
2. Select **Format 1** through **Format 6** and tick the columns you want to hide in that format. Each format has its own selections.
3. Click **Update**. The selections apply to your user account across contacts whenever you open that format. Refresh any ledger pages you already have open to load the new selections.
4. To make a column available in the Ledger tab again, clear its checkbox in your profile and click **Update**. The ledger's **Column visibility** menu controls the columns available for that view. The table keeps one column visible if the combined selections would hide them all.

If a saved ledger link shows **404 Not Found**, search for the contact in the current business and open **Ledger** from its contact record.

On the cloud installation, open the contact's **Payments** tab to delete a sale payment entered in the cloud, including one applied to a workstation invoice. You need permission to delete sale payments. The cloud installation protects workstation-entered sale payments from deletion.

> 💡 **Tip:** Use the date filter to see transactions for a specific time period.

---

## How to Record a Payment

### Print a compact contact payment voucher

For a contact with a recorded payment, open **Payments**, select the payment reference and choose **Print** in the modal. Use A4 or Letter in portrait orientation. Check that the preview includes each transaction and the net total. Longer vouchers can continue onto another page.

### Print grouped payments from the Payments tab

Open a contact with a split payment and select Payments. Choose Print and find the reference. One row shows the net amount and the number of transactions. The total counts that amount once. To inspect individual allocations, expand the reference with **+** on the Payments tab.

### Save grouped payments from the Payments tab as PDF

Open a contact with a split payment and select Payments. Choose Export to PDF and find the reference. One row shows the net amount and the number of transactions. The total counts that amount once. To inspect individual allocations, expand the reference with **+** on the Payments tab.

### Export grouped payments from the Payments tab to Excel

Open a contact with a split payment and select Payments. Choose Export to Excel and find the reference. One row shows the net amount and the number of transactions. The total counts that amount once. To inspect individual allocations, expand the reference with **+** on the Payments tab.

### Count grouped payments once in the Payments tab

Open a contact with a split payment and select **Payments**. Find the page containing the payment and search for its reference. The summary row shows the net amount. Select **+** to expand allocations or **−** to collapse them. Searching collapses the details. **Total** includes each summary once across the current page, even when search hides other rows.

### Record a payment

### Receiving Payment from a Customer

In **Pay Due Amount**, **Full ledger balance** shows the account total for staff with access to all locations. Staff with restricted access see the balance for the payment location shown beside the balance. **Amount** defaults to the net **Today Pay** total for the current location and date filters, including outstanding workstation invoices synced to the main installation. Review the invoice allocations before saving. Check the main installation for payments already received before collecting against a synced invoice on a workstation, as the workstation's local copy can still show the earlier balance.

1. Go to **Contacts → Customers**.
2. Click the **Actions** button next to the customer.
3. Select **Pay** (or go to **Sale → Pay Customer**).
4. Enter the payment details:
   - **Amount** — How much is being paid
   - **Payment Method** — Cash, Card, Bank Transfer, Cheque, etc.
   - **Payment Note** — Any reference information
5. Click **Pay** to record the payment.

📸 *[Screenshot: The customer payment popup with amount and method fields]*

### Settle sales against returns at zero in Contact Payment

You need permission to receive sales payments and access to the locations of the outstanding sale and sale returns. The documents must belong to the same customer.

1. In **Customers**, open **Actions → Payment Receiving** for the customer. You can also use **Pay Due Amount** on the contact page.
2. In **Contact Payment**, check **Location**, **Paid on** and **Payment Method**. Use **Cash** for this example. Use **Outstanding Invoices by**, **From** and **To** to find the documents.
3. Review **Today Pay**. Keep the sale positive and the returns negative. For a sale of 100.00, use one return of −100.00 or two returns of −60.00 and −40.00. Set unrelated rows to 0.00.
4. Set **Amount** to 0.00 and confirm **Difference** is 0.00. Choose **Save** or **Save and print**.

The receipt shows the sale and returns under one reference with a total of 0.00. No cash is due. Fully covered documents show **Paid**. A document with an outstanding remainder stays **Partial**. If all rows are zero, the amounts differ or an allocation exceeds the outstanding amount, review **Today Pay**. If another payment changed a balance, reopen **Contact Payment** to refresh the amounts.

### Paying a Supplier

1. Go to **Contacts → Suppliers**.
2. Click the **Actions** button next to the supplier.
3. Select **Pay** (or go to **Purchases → Pay Supplier**).
4. Enter the payment details.
5. Click **Pay** to record it.

📸 *[Screenshot: The supplier payment popup]*

### Settle purchases against returns at zero in Contact Payment

You need purchase payment permission and access to the locations of the received purchase and its finalized returns.

1. Open **Suppliers → Actions → Payment to Supplier** or select **Pay Due Amount** on the supplier page.
2. In **Contact Payment**, check **Location** and **Paid on**. Under **Today Pay**, use a positive purchase amount and negative purchase returns for this supplier. For example, 100.00 offsets −60.00 and −40.00. Leave unrelated rows at zero.
3. Set **Amount** to 0.00. Confirm **Difference** is 0.00, then choose **Save** or **Save and print**.

Fully covered documents show **Paid**. The receipt lists the allocations under one reference and totals 0.00. If the buttons stay disabled, check that both sides have nonzero amounts within the outstanding balances.

---

## How to Import Contacts from a File

If you have a large list of contacts in a spreadsheet, you can import them all at once:

1. Go to **Contacts → Import Contacts**.
2. Download the **sample file** by clicking the template link — this shows you the correct format.
3. Fill in your contacts using the same column layout as the sample.
4. Save your file as **.csv** or **.xlsx** format.
5. Click **Browse** and select your file.
6. Click **Submit** to start the import.
7. The system will show a summary of how many contacts were imported.

📸 *[Screenshot: The import contacts page with the file upload area]*

> ⚠️ **Important:** Keep contact data in the columns shown in the template. The first 33 columns are imported; any additional columns are ignored. Customer groups named in the **Customer Group** column are created automatically if they do not already exist for your business. New groups start with a 0% discount.

---

## Managing Customer Groups

Customer groups let you organise customers into categories (e.g., "Wholesale", "Retail", "VIP") and offer group-specific pricing.

### How to Create a Customer Group

1. Go to **Contacts → Customer Groups**.
2. Click **Add** at the top right.
3. Enter:
   - **Group Name** — e.g., "Wholesale Buyers"
   - **Price Calculation Type** — Choose a percentage or a selling price group.
   - **Calculation Percentage** — The percentage adjustment when **Percentage** is selected.
   - **Selling Price Group** — Choose a normal group price, or choose **Last Cost** to sell at the latest purchase cost before sales tax.
4. Click **Save**.

📸 *[Screenshot: The Add Customer Group form]*

When a customer assigned to a **Last Cost** group is selected on a sale, each product uses its most recent purchase unit cost before sales tax. The product's configured sale tax is applied normally. If there is no purchase history for a variation, its default purchase cost is used.

### How to Assign a Customer to a Group

1. Edit the customer's contact details.
2. Look for the **Customer Group** field.
3. Select the appropriate group from the list.
4. Click **Update**.

---

## Contact Map

If your contacts have addresses, you can view them on a map:

1. Go to **Contacts → Contact Map**.
2. You'll see pins on the map for each contact with a valid address.
3. Click any pin to see the contact's name and details.

📸 *[Screenshot: The contact map view with location pins]*

---

## Settings & Options

| Setting | What It Does | Where to Find It |
|---|---|---|
| **Default Contact ID Prefix** | Sets a prefix for the existing default auto-generated Contact ID | **Settings → Business Settings → Prefixes** |
| **Contact ID Generator Prefix** | Sets a prefix for IDs from a saved Contact ID Auto Generator | **Merchants → Contact ID Auto Generate** |
| **Credit Limit** | A limit of 0.00 requires full payment on final sales. A blank limit leaves credit unrestricted by this setting. | Set per contact when editing |
| **Pay Terms** | Default payment terms for new contacts | Set per contact or in Business Settings |
| **Custom Fields** | Extra fields to track additional information | **Settings → Business Settings → Custom Labels** |

---

## Common Questions

**Q: Can I delete a contact?**
A: You can only delete contacts that don't have any transactions. If a contact has transactions, you can make them inactive instead.

**Q: How do I find a contact quickly?**
A: Use the search bar at the top of the contacts list. You can search by name, phone number, or contact ID.

**Q: What does "Opening Balance" mean?**
A: This is the amount a contact owed you (or you owed them) from before you started using {application_name}. It helps you track your complete payment history.

**Q: Can I export my contacts list?**
A: Yes! Look for the **Export** buttons (CSV, Excel, PDF, Print) above the contacts table.

---

## Tips & Best Practices

- 📌 Always enter an email address — it's needed for sending invoices and notifications
- 📌 Use **Customer Groups** to easily apply wholesale vs. retail pricing
- 📌 Set **Credit Limits** to prevent over-selling on credit
- 📌 Review the **Ledger** regularly to follow up on overdue payments
- 📌 Import contacts from a spreadsheet when first setting up — it saves hours of manual entry
