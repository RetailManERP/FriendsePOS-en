# Sales & POS (Point of Sale)

Sales are how your business earns money. {application_name} gives you two ways to sell: the fast **POS Screen** for counter sales, and the detailed **Direct Sale** form for more complex transactions. This guide covers both.

---

## What You'll Learn

- How to make a sale using the POS screen
- How to make a direct sale
- How to manage quotations and sales orders
- How to process returns and refunds
- How to handle discounts and promotions
- How to manage the cash register

---

## Part 1: POS (Point of Sale) — Quick Counter Sales

The POS screen is designed for fast, face-to-face sales — like at a shop counter or restaurant.

### Start POS bills with no commission agent selected

1. In **Business Settings → Sale**, choose the register location. For **Commission Agent** or **Commission Agent 2**, choose a selectable list, tick **Default None** and click **Update Settings**.
2. Reopen POS. Each checked dropdown shows **None** beneath its label. Choose an agent for the current bill or leave it unassigned if optional.
3. After checkout, the next bill starts with the location's defaults. If **Default None** is off, the empty dropdown displays its usual prompt.

### Check commission agents when editing a POS bill

Open the bill in POS edit. If **Default None** is enabled for an agent dropdown at the bill's location, it shows the saved agent or **None** if unassigned. You can select **None** to clear an optional, editable assignment. Required fields need an agent before you save.

### Edit a POS bill without duplicate product rows

Before starting, sign in with an account allowed to edit POS sales.

1. Open **Sales List** and select **Actions → Edit** for the POS bill.
2. Check each saved product and quantity in the cart before making changes.

Each saved sale line appears once, even if the location has duplicate stock-detail records for that product variation. The quantity comes from the saved invoice line.

### Save a sale for later

On the Big Buttons screen, tap **Draft** beside **Sales** in the bottom bar. With items in the cart, this saves the sale for later. With an empty cart, it opens recent transactions so you can select a saved draft if your role allows it.

To change the name, select your location in **Business Settings → POS**. Enter a **Draft Custom Label** beside **Disable Draft**, then save. Leave the field blank to restore **Draft**. The new wording appears on buttons, lists, reports and default print headings. Custom invoice headings keep their own text.

When you reopen a draft, check the customer, quantities and payment controls in the Big Buttons cart. **EXIT** takes you to the POS list. Save the draft first if you need it later. Use **Logout** to sign out.

### Keep the customer display on a second monitor

1. In Windows Display settings, select **Extend these displays**.
2. Turn on **Business Settings → POS → Enable Customer Display** and open the POS. Allow pop-ups for the site.
3. If the customer window shows **Enable automatic placement**, click it and allow Chrome to manage windows.
4. Drag the customer window to its preferred position on the second monitor. Open the POS again in the same browser profile to reuse that position.

Each till saves the position locally for this business. Drag the window again to change it. Width and height still follow the POS settings. If the second monitor is disconnected, reconnect it and reopen the POS to use the saved position again.

### Scan a regular SKU that starts with the scale prefix

Enter the full code in the SKU field and press **Enter**. When the scale prefix is **22**, the POS first looks for an exact SKU. A normal SKU such as **221234** can therefore sell normally. Entering **22** by itself should only sell an item whose exact SKU is **22**. The scale reader receives a longer matching code only when the regular lookup fails.

The combined product search on POS and **Add Sale** follows the same rule for numeric scale scans when SKU search is enabled. Select a suggestion explicitly when searching by partial name. If the missing-item warning appears, click **OK** and rescan any items passed through while it was open.

### Check the displayed customer and unit price

A business customer can have a **Business Name** and no personal name. Check that name in the customer field when starting or editing a sale, including a default walk-in customer. If prompted, search by business name and select the matching account.

When **Is Tax Inclusive on POS?** is on at the selected location, **None** on the product lets the location determine how to show the price. For example, if one unit costs 1.90 including 0.32 tax, the unit price and subtotal can both show 1.90. The tax is already included. A customer with the inclusive option unticked does not switch off this location setting. Check explicit product tax types separately.

### Print a receipt from the browser

1. On the till, open **Hardware Setup → Printers**, choose **Browser based** for **Receipt printer** and save.
2. Check that receipt printing is enabled for the sale. Finalize using a checkout option that requests a receipt. The browser can show print preview without a connected Windows Hardware Service.
3. If no preview appears, check whether you chose a save-only action, suspended the sale or used a separate payment or printer workflow. Look up the saved invoice and reprint it if needed. Avoid entering the sale twice.

### Complete an equal-value exchange

1. If your user account allows negative quantities for returns, add the replacement and the returned product as separate lines. For example, enter **1 × 550.00** for the replacement and **−1 × 550.00** for the return.
2. Verify both lines and check **Total Receivable** after tax, discounts and any charges. A total quantity of zero alone does not mean the prices match.
3. When the amount due is **0.00**, tap **Cash** to finalize. Alternatively, open **Multiple Pay**, leave all payments at **0.00** and select **Save** or **Save and print**.

The invoice is settled with no payment or change, even for a customer with a zero credit limit. If the replacement costs more, collect the difference for that customer.

### Save a sale with valid product quantities

1. On **Add Sale** or **POS Sale**, check each **Quantity** field before finalizing.
2. Enter a nonzero quantity for each product row, or remove a row that should not be included.
3. For a return or exchange, enter a negative quantity when your account allows it.

The final sale is rejected with the row number if any product quantity is zero. The same check applies when editing a sale.

### Finalize a sale for a customer with a zero credit limit

A **0.00** credit limit requires full net payment on the final invoice. A blank limit leaves the customer unrestricted by this setting. For a bill of 100, a payment of 120 with 20 change counts as 100. A payment of 80 leaves 20 to collect.

| Workflow | Check before finalizing |
| --- | --- |
| POS or direct sale, new or edited | Check the total after discounts, taxes and rounding. Combine saved and new payments and subtract change. If payment entry is restricted, ask an authorized cashier to record the balance. |
| Draft or quotation | Quick conversion checks existing payments. If blocked, open the document for editing, record full payment and finalize. A zero-total invoice needs no payment. |
| Sales order | Use **Add Sale** with the same customer. Confirm the quantities being invoiced now and check payments actually recorded against this invoice. |
| Suspended POS sale | Resume the held bill and check payments again, even if you only changed payment details. Clear any shortfall before releasing the sale. |

For a **Dojo** card payment, wait for confirmation before changing the cart. If capture succeeds and saving fails, verify the terminal transaction and sale record before retrying. Avoid charging the customer again. A decline, cancellation or timeout does not complete checkout.

### How to Make a POS Sale

1. Go to **POS Sale → POS Sale** from the left sidebar.
   If **Force Enter Customer on Each Sale** is enabled, type part of the customer's name, business name or phone number in **Select Customer**. Tap the correct match or use the arrow keys and Enter. A unique customer ID selects the customer automatically. This also applies to **Big Buttons**.
2. The POS screen opens with:
   - A **Search Bar** at the top to find products
   - **Product Suggestions** on the right (if enabled)
   - A **Cart** on the left showing added items. The **Subtotal** column shows each line amount without a currency symbol.

3. **Add products** to the cart:
   - Type the product name in the search bar and click the result, OR
   - Scan a barcode with your scanner, OR
   - Click a product from the suggestion grid

   If a scanned barcode has no match, the POS pauses scanning. Click **OK** to resume. Check the cart and rescan any items that were waiting behind the missing barcode or scanned during the warning.

4. **Adjust quantities**: Click the quantity number to change it, or use the + / − buttons.

5. **Apply discounts** (optional): Click the discount icon next to an item to add a per-item discount.

6. Click the **Pay** button (or press the keyboard shortcut).

7. The **Payment Screen** appears:
   - Enter the **Amount Received** from the customer
   - Choose the **Payment Method**: Cash, Card, Cheque, Bank Transfer, Custom
   - The system shows the **Change Due** automatically
   - Add a **Payment Note** if needed

   When **Disable Change Return on Overpay** is turned off in Business Settings, any amount received above the sale total is recorded as change returned, not as customer credit. If you need to correct products, quantities, discounts, payment amount, or payment method, edit the sale through POS or Sell so the sale total and change return are recalculated together. Editing a payment alone cannot create a new overpayment.

8. Click **Finalise** to complete the sale.

   If a required **Agent 1** or **Agent 2** field shows a warning, select the agent in each highlighted dropdown. Your business may use different labels for these fields. The warning clears when you make a selection. Press the payment button again to finish the same sale without refreshing the page.

   **Invoice Tax** applies to the bill separately from tax on each product. If the POS says the invoice tax is unavailable, review the selected rate or ask a manager to check the location’s default sales tax. Confirm the total before retrying. If invoice tax is hidden and the removed default charged zero, checkout keeps the product taxes and saves without an extra invoice tax.

9. The **Receipt** appears:
   - Click **Print** to print the receipt
   - Click **Email** to send it to the customer
   - Click **New Sale** to start the next transaction

For automatic receipts, open **Settings → Hardware Setup** on the cashier’s PC. Select the sale location and **This terminal**, choose the **Receipt printer**, then click **Save hardware setup** and reload the POS. Choose **Browser based** to use the print dialog. If a receipt fails to print after a successful sale, find the invoice in **Sales List** and choose **Actions → Print Invoice**. Do not submit the sale again.

For **Dojo Pay**, wait for **Payment Received**, then choose **Yes** or **No** at the receipt prompt. The sale clears and the right-side POS buttons become available for the next sale.

📸 *[Screenshot: The POS screen with products in cart and the Pay button highlighted]*

📸 *[Screenshot: The payment popup showing amount received, change due, and payment method]*

---

### Check profit before checkout

If **Show Total Profit** is enabled for your user, open the right-side **POS Menu**. **Total Profit** estimates gross profit after line discounts and before bill-level discounts. It excludes item tax and counts the cost of free units.

The estimate uses the latest received cost at the selected location, falling back to the variation's default purchase cost. A dash means a row has no cost available. The final report may differ if checkout allocates stock from a different purchase batch.

### POS Keyboard Shortcuts

Speed up your work with these shortcuts:

| Shortcut | Action |
|---|---|
| `F2` | Open the payment screen |
| `F4` | Cancel the current sale |
| `F5` | Hold / Suspend the sale |
| `F7` | Add a new customer |
| `F9` | Quick add product |
| `Ctrl + P` | Print last receipt |

> 💡 **Tip:** These shortcuts can be customised in **Settings → Business Settings → POS Sale → Keyboard Shortcuts**.

---

### How to Suspend and Resume a Sale

If a customer needs to step away:

1. During a sale, click **Suspend** (or press `F5`).
2. To continue a held bill, open **View Suspended Sales** from the POS menu.
3. Choose the suspended sale and review the cart and recorded payments.
4. Collect any remaining payment required by the customer’s credit limit and finalize.

---

### View a recent sale from the POS screen

1. Open **Recent Transactions** on the POS screen.
2. Select the sale you want to inspect.
3. Click **View** to open the sale details modal. Available actions depend on your sales permissions.

The details modal shows the invoice, customer, products, totals, and payment status. Use its print buttons when you need a final invoice or packing slip.

### View WooCommerce orders from the POS screen

1. Open the cashier's **User Settings → POS**, tick **Show WooCommerce Orders Tab**, and save. The checkbox is off by default.
2. Open **Transactions → WooCommerce Orders** on the POS screen. The tab is available when the business's subscription package or encoded license includes WooCommerce.
3. Select an order to view its details, or click **Next** to browse older orders. The list shows synced orders at the current POS location according to the cashier's sales and draft permissions.

---

### How to Open and Close the Cash Register

**Opening the Register:**
1. When you start the POS, you'll be asked to **Open Register** if one isn't already open.
2. Enter the **Opening Cash Amount** — the money already in the drawer.
3. Click **Open Register**.

**Closing the Register:**
1. Click the **Close Register** button on the POS screen.
2. Count your cash and enter the **Closing Amount**.
3. The system compares your count with what it expects.
4. Review any differences.
5. Click **Close Register** to finish your shift.

📸 *[Screenshot: The Close Register screen showing expected vs. actual cash amounts]*

---

## Part 2: Direct Sales — Detailed Sales

The direct sale form gives you more control for invoices, shipments, and detailed transactions.

### Check the location before entering items

Start **Add Sale** and check the signed-in user’s default location. If it is unavailable, the form can select an eligible register location or the first permitted location. Confirm the branch and its prices before entering items. A copied invoice uses the source location.

### Save an equal-value exchange on Add Sale or Edit Sale

1. Open **Add Sale** or choose **Edit** on the invoice in **Sales List**. Check the customer and location. Your user account must allow negative quantities for returns.
2. Enter the replacement as **+1** and the return as **−1** on separate rows. At 550.00 each, the line amounts are 550.00 and −550.00.
3. Check **Total Payable** after all charges and discounts. If it is **0.00** and there are no existing payments, leave payment at **0.00**, choose **Final** and click **Save**. The invoice is settled and both rows remain on it.

When editing an invoice that already has payments, review those payments separately. If the new item costs more, a customer with a zero credit limit must pay the difference.

### Reuse products from a previous invoice

1. In **Sales List**, hover over the customer name to check the customer ID. Open the intended invoice’s **Actions → Download Excel**.
2. In **Add Sale**, choose the location and customer, then **Import Products**. Select the downloaded .xls file. It uses the same columns as the sale import template.
3. Check SKUs, base-unit quantities, prices and percentage discounts. Keep leading zeros in SKUs. Free units appear on separate zero-price rows. A fixed or combined discount can appear as a reduced price with zero extra discount. Avoid applying it twice.
4. Verify taxes, invoice-wide discounts and payments before saving. The file supplies product lines only. Saving creates a new invoice with its own number. If the import rejects a price or discount, check permissions and the maximum discount allowed.

### Check tax on large quantities

For a price of 1,725.00 before tax and an 18% rate, unit tax is 310.50. For 1,286 units, the pre-tax amount is 2,218,350.00, tax is 399,303.00 and the inclusive value is 2,617,653.00. Use the fractional unit tax even when the screen displays whole amounts. On a **Classic** receipt with the pre-tax column enabled, read **Amount** before **Sales Tax Rate**. Check any invoice-level percentage tax after invoice discount.

### How to Create a Direct Sale

1. Go to **Sale → Add Sale** from the left sidebar.
2. Fill in:
   - **Customer** — Choose or search for a customer
   - **Business Location** — Which shop/warehouse
   - **Sale Date** — When the sale was made
   - **Invoice Number** — Auto-generated
   - **Customer Group** — Optionally narrow customer search results by group. **All** is selected by default; this filter is shown only when at least one customer group exists.
   - **Selling Price Group** — The selected location's **Default Selling Price Group** is applied to new product rows. Choose another group from the dropdown when you need a different price list.
3. Add products by searching or scanning.
4. For each product, set:
   - **Quantity**
   - **Unit Price** — Can override the default
   - **Discount** — Per-item discount
   - **Tax** — Per-item tax
5. Add any **overall discount** or **shipping charges**.
6. In the **Payment** section, enter payment details.
7. Click **Save** to record the sale.

The same **Customer Group** filter is available when editing a sale. It only filters customer search results; it does not change the selected customer's group.

When you change the Business Location before adding products, the sale form updates its default selling price group to match that location. If the location has no default group, product default prices are used unless you select another group.

### Copy an invoice

1. Open the **Sales List** and choose **Actions → Copy Invoice** on a finalized sale.
2. Review the prefilled customer, location, product quantities, prices, discounts, taxes and shipping details. Edit any values for the new sale.
3. Check the new sale date, enter any payment for this sale, and select **Save** or **Save and Print**.

Add Sale starts with its usual date and a zero payment amount. The invoice number is assigned when you save. Select current lots or serial numbers where required, and add attachments for the new sale as needed. **Save** returns to the Sales List. **Save and Print** opens the new invoice for printing.

### Update selected invoices

#### Module Overview
Invoice Maintenance updates the transaction date or commission agent on multiple selected sales invoices from the Sell list.

#### Purpose of the Feature
It lets authorized users correct invoice dates or reassign commission agents in one operation rather than opening and editing invoices one at a time.

#### User Access / Permissions
Users need **Sell Update** or **Direct Sell Update** permission. The operation also respects the user's permitted Business Locations and the normal invoice edit restrictions.

#### Step-by-Step Usage Instructions
1. Go to **Sell → Sells** and select the invoices to update.
2. Select **Invoice Maintenance** at the bottom of the list.
3. Choose **Update Transaction Date**, **Update Commission Agent**, or **Update Commission Agent 2**.
4. Enter the new transaction date or choose the commission agent to assign. Choose **None** to clear an agent assignment.
5. Select **Apply** and confirm the number of selected invoices.

#### Field Descriptions
| Field | Type | Description |
|---|---|---|
| Maintenance type | Dropdown | Select which invoice information to update. |
| Date | Date picker | The new transaction date to apply to every eligible selected invoice. |
| Commission Agent | Dropdown | Agent to assign to each eligible invoice, or **None** to clear the assignment. Available when commission agent tracking is configured. |
| Commission Agent 2 | Dropdown | Second agent to assign to each eligible invoice, or **None** to clear the assignment. Available when second commission agent tracking is configured. |

#### Business Logic / Workflow
The operation checks the entire selection for access and permission before making changes. Eligible final sale invoices are updated while preserving each invoice's existing time of day when the transaction date is changed. Commission agent choices are limited to the business's configured agent type. Invoices blocked by integration or tax-authority restrictions, paid-invoice permissions, edit-period limits, or an existing return are skipped and reported; other eligible invoices in the selection are still updated. Each changed invoice appears in the **Activity Log** report with the maintenance action and selected value.

#### Notes or Important Considerations
Invoices issued through integrations or with tax-authority invoice numbers, paid invoices restricted by the user's permissions, invoices with returns, and invoices outside the allowed edit period are skipped. The result reports which invoices were skipped. Sales orders, drafts, and quotations are not eligible. Updating an invoice's transaction date does not change payment dates.

### Save Direct Sale header defaults

#### Module Overview
The Direct Sale header contains customer, payment-term, sale-status, and other information used when creating a sale.

#### Purpose of the Feature
Saved defaults reduce repeat entry by restoring commonly used header choices on the next Direct Sale.

#### User Access / Permissions
Users who can create Direct Sales or Sales Orders can save and reset their own defaults.

#### Step-by-Step Usage Instructions
1. Open **Sale → Add Sale** and choose the header values you want to reuse.
2. Select **Set Default**. The choices are saved for your user account and used on later Direct Sale forms.
3. Select **Reset** to clear your saved choices and return to the normal business and customer defaults.

#### Field Descriptions
| Field | Type | Description |
|---|---|---|
| Customer Group | Dropdown | Restores the customer search filter selection. |
| Selling Price Group | Dropdown | Restores the selected selling price group, when available. |
| Type of Service | Dropdown | Restores the selected service, when enabled. |
| Pay Term | Number and dropdown | Restores the payment-term number and whether it is measured in days or months. |
| Is Tax Inclusive? | Checkbox | Restores whether sale prices include tax. |
| Status | Dropdown | Restores the selected sale status on forms where the status can be chosen. |
| Sub-Status | Dropdown | Restores the selected sub-status when the feature is enabled. |
| Agent 1 and Agent 2 | Dropdowns | Restore available agents unless **Default None** is enabled for that field at the location. |

When **Default None** is enabled under **Business Settings → Sale**, the corresponding dropdown starts at **None** on a new direct sale, quotation or sales order. Select an agent if required. A copied document keeps its available agents, and editing a sale keeps its assigned agents. Clearing **Default None** restores your saved preference.

#### Check commission agents on Sell Edit

Open **Sales List → Actions → Edit**. Each commission agent dropdown uses the sale's location settings. When **Default None** is checked, an unassigned field shows **None**. With it off, an unassigned first agent defaults to the signed-in user and the second stays unassigned. Saved agents remain selected in either case. Choose an agent for each required field before saving.

#### Business Logic / Workflow
Defaults are saved per user and applied when a new Direct Sale form is loaded. The Customer field is intentionally excluded so each sale can use the customer selected for that transaction. An agent choice that is no longer available is ignored by the form. The active register and Business Location continue to control the sale location.

#### Notes or Important Considerations
Sale Date, Invoice No., Ref. No., and attached files are transaction-specific and are not saved as defaults. Resetting clears saved preferences but does not change the values on the form that is already open.

### Quick-add a customer with the selected group

#### Module Overview
The customer quick-add form lets you create a customer without leaving the sale.

#### Purpose of the Feature
It saves time and keeps a newly added customer in the group currently selected on the sale.

#### User Access / Permissions
You need permission to create customers to use the **Add new customer** option.

#### Step-by-Step Usage Instructions
1. Select a **Customer Group** on the sale.
2. Search for the customer. If no match appears, choose **Add as new customer**.
3. Complete the contact details and confirm the same **Customer Group** is selected.
4. Save the contact to return to the sale.

#### Field Descriptions
| Field | Type | Description |
|---|---|---|
| Customer search | Search | Finds existing customers or starts quick-add when no match is found. |
| Customer Group filter | Dropdown | Filters customer search and supplies the initial group for quick-add. |
| Customer Group | Dropdown | The group assigned to the new customer; initially matches the sale filter. |

#### Business Logic / Workflow
The selected sale group is copied into the new contact form when quick-add opens. Saving the contact assigns that group to the customer.

#### Notes or Important Considerations
Changing the group in the contact form affects the new customer only. The sale filter continues to control customer search results.

📸 *[Screenshot: The direct sale form with customer, products, and payment sections]*

---

## Quotations

A quotation is a price estimate you give to a customer before they decide to buy.

### How to Create a Quotation

1. Go to **Sale → Add Quotation**.
2. Fill out the form just like a sale, but the status will be "Quotation".
3. Click **Save**.

### Copy a Quotation

1. From the **Quotations List**, choose **Actions → Copy Quotation**.
2. Review the prefilled **Add Quotation** form and change the customer, products, quantities, or other details as needed.
3. Select **Save** or **Save and Print** to create a separate quotation with its own number.

Opening the form leaves the Quotations List as it was. The copy starts with the usual new-quotation date. Attach files for the new quotation if needed.

### Convert a draft or quotation to a final sale

1. Open **Drafts List** or **Quotations List** and check the saved document. For an equal exchange, verify both line amounts and the final total. For example, +550.00 and −550.00 give 0.00 when there are no other charges.
2. Choose **Actions → Convert to invoice** and confirm. This action must be enabled and available to your role. For a POS draft, open a register first.
3. Find the final invoice in **Sales List**. A zero-total exchange with no previous payments shows **Paid**, with 0.00 paid and 0.00 due. Both product lines remain on the invoice.

Quick conversion uses saved payments and does not collect a new payment. If the saved total disagrees with the line amounts, open the document and review the quantities, prices, discounts and charges before saving again. For a customer with a zero credit limit, collect any outstanding difference when finalizing through the edit form.

---

## Sales Orders

Sales orders track confirmed orders that haven't been delivered yet.

1. Go to **Sale → Sales Orders** to view all orders.
2. Click **Add Sale** and set the sale type to **Sales Order**.
3. To invoice the items, open **Add Sale** for the same customer, select the order and verify the quantities and payment required for this invoice.

📸 *[Screenshot: The Sales Orders list with status indicators]*

---

## Sell Returns & Refunds

### View payment details on sale returns

1. With permission to view the return, open **Sales → Sale Returns List** and select **Actions → View**.
2. Below the products, check **Payment info** for the date, transaction number, location, amount, payment mode and payment note. Scroll horizontally to see all columns.
3. Compare **Return Total**, **Total paid** and **Total remaining**. A fully settled return shows 0.00 remaining. If the original sale shares the payment reference, only the return allocation appears here.
4. Review **Sale note** and **Staff note** above **Activities**. These notes belong to the return.

For a business customer, verify the **Business Name** on the new or edited return. Check the same name when viewing the saved return and in the print preview.

When a customer returns a product:

1. Go to **Sale → List Sell Returns** (or find the sale and click **Actions → Return**).
2. Click **Add** to create a new return.
3. Select the original sale.
4. Enter the quantity being returned for each product.
5. Choose how to refund:
   - **Cash** refund
   - **Credit** to the customer's account
6. Make sure the total refund does not exceed the calculated value of the returned items. The system blocks a larger refund.
7. Click **Save**.

Stock will be restored and the customer's balance will be updated.

When choosing a customer on a return form, search results display the customer's saved name; the contact ID may appear alongside it when contact IDs are shown in search results.

📸 *[Screenshot: The sell return form showing items being returned]*

### Direct sale returns

In **Sale Returns**, click **Add** to start a direct return. Select the customer and return location, enter the returned quantities, and save. Available stock updates immediately at that location. Editing a saved return applies the difference between the old and new quantities. Open or reload **Products → Stock Quantity Report** to check the updated quantities.

### Commission agents on direct sale returns

1. In **Business Settings → Sale**, select the location and tick **Enable Direct Sale Return**. For **Commission Agent** or **Commission Agent 2**, choose **Select from user's list** or **Select from commission agent's list**. Tick **Default None** for each dropdown that should start empty and click **Update Settings**.
2. With access to direct returns, open **Sale Returns List → Add**. Choose **Business Location** first. Changing to a location with different agent settings reloads the dropdowns. Each checked field starts at **None**. Choose an agent for each required field before saving.
3. To edit a direct return, choose **Actions → Edit** in **Sale Returns List**. Saved agents remain selected. An unassigned field with **Default None** checked shows **None**. To clear an optional assignment, choose **None** and save.

Returns opened from an original sale keep the invoice's agents.

### Return scheme items

1. In **Business Settings → Sale**, enable **Enable Scheme Quantity** for the location. In the user's security role, grant **Enable Scheme Quantity Column** and allow the user to edit it.
2. On a direct sale return or a return opened from the original invoice, enter paid units in **Return Quantity** and free units in **Scheme Quantity**. The same fields are available when editing a return.
3. For a scheme-only return, enter zero paid units and save the scheme quantity. Stock increases by the returned units and the refund stays at zero. For an invoice-linked return, the scheme quantity is limited to the scheme units on the original sale.

In **Product Stock History**, look for separate **Sale Scheme** and **Return Scheme** rows. A scheme sale reduces profit by the item's cost, and a scheme return adds that cost back.

---

## Offline Sales Synchronization

1. From the offline workstation, open **Synchronization** and choose **Upload Synchronization**.
2. Run the available sale synchronization action and wait for its result.
3. On the cloud application, open the Sales list and confirm the invoice and its payment status.

Sale payments are uploaded with their sale so a locally paid invoice can remain **Paid** in the cloud. After sale synchronization, new and existing invoice payments are reconciled against the cloud invoice and the cloud status is checked before local rows are marked synced. Confirm the status in the cloud Sales list after synchronization completes. If it remains **Due**, check the sync result for the failed invoice.

### Reconcile a workstation with the cloud

- **Products** — Run **Download Synchronization → Products → Sync**. Wait for the check for older missing products as well as recent changes. Compare matching filters and specific SKUs.
- **Sales** — Run **Upload Synchronization → Sales → Sync**. The first manual check may take longer while it verifies older rounded or discounted bills in batches. Compare totals, net payments, balance and payment status for the same workstation and dates. Check pending invoices before retrying. Update the cloud Connector if prompted.
- **Returns** — Upload the original sale first. Retry **Sale Returns → Sync** separately and check its own last-sync time. Review conflicting totals and refunds before retrying.
- **Other transactions** — Automatic sync and **Sync All** include sales, sale returns, purchases and expenses for authorized users. Recent returns may wait for the next automatic run.
- **Register closes** — A pending close can appear alongside a successful sales upload. Check the reported register ID and the cloud Connector before retrying. Confirm uploaded sales in the cloud first.

For a table order, check the **Table** column in the cloud Sales or POS list after uploading. If a matching workstation invoice was uploaded with a blank table, retry the upload to restore its table when the sale qualifies for retry.

---

## Discounts & Promotions

### Per-Item Discount
- While creating a sale, click the **Discount** field next to any product and enter a percentage or fixed amount.

### Limit per-item discounts by user

Set **Allow Discount Percent on Sales** on each user who needs a per-item discount limit. The same percentage cap applies whether the row's **Discount** field uses **%** or the currency option.

**Prerequisites:** Your account needs permission to update users. The cashier needs permission to edit inline product discounts on the sale form.

1. Open **User Management → Users** and choose **Actions → Edit** for the user.
2. Enter the maximum in **Allow Discount Percent on Sales** and save the user. Leave it blank when the user should have no limit.
3. On **Add Sale**, **Edit Sale**, or POS create/edit, enter a row discount as a percentage or fixed currency amount.
4. For a fixed amount, keep it at or below the allowed percentage of that product's **Unit Price**. For example, a 10% limit on a 30.00 unit price permits 3.00. A higher value shows a validation message and is rejected when saving.

The server checks the same cap when the sale is submitted, including edits.

### Limit Bill Discount by user

Users with a value in **Allow Discount Percent on Sales** have the same percentage cap for **Bill Discount** in Sell and POS. When **Bill Discount 2** is enabled in Sell, its amount shares the cap with the first bill discount.

**Prerequisites:** Your account needs permission to edit the user. The cashier needs permission to edit invoice discounts in POS or access to the bill discount fields in Sell.

1. Open **User Management → Users** and choose **Actions → Edit** for the user.
2. Enter the maximum in **Allow Discount Percent on Sales** and click **Update**. Leave the field blank to remove the limit.
3. On **Add Sale**, **Edit Sale**, POS create or POS edit, open **Bill Discount** and choose **Percentage** or **Fixed**.
4. Keep the discount within the same cap in either mode. For a product subtotal of 30.00 and a 10% limit, up to 3.00 is allowed. The form displays the currency value with the limit.

The save check uses the product subtotal after product discounts. A higher bill discount is rejected when the sale is submitted.

### Apply a Discount to All Products in Sell
1. On the Add Sale or Edit Sale page, click the **Discount** column heading above the product list.
2. Choose **%** to enter a percentage, or choose the currency symbol to enter one total discount amount for the products.
3. Enter the discount and click **Apply**. A fixed total is converted to one percentage using the combined value of eligible products and their quantities.
4. Review the product rows and sale total before saving.

### Overall Discount
- At the bottom of the sale form, find the **Order Discount** field and enter the overall discount.

### Managed Discounts
1. Go to **POS Sale → Discounts** (or **Sale → Discounts**).
2. Create a discount with:
   - **Name** — e.g., "Summer Sale 10%"
   - **Discount Type** — Percentage or Fixed
   - **Amount** — The discount value
   - **Start Date** and **End Date** — When the discount is active
   - **Priority** and **Applicable Products** — Fine-tune which products qualify
3. Click **Save**. The discount applies automatically.

📸 *[Screenshot: The Discounts list and Add Discount form]*

---

## Shipments

Track deliveries for your sales:

1. Go to **Sale → Shipments**.
2. View all pending and completed shipments.
3. Update the shipping status as orders are delivered.

📸 *[Screenshot: The Shipments page with status tracking]*

---

## Settings & Options

| Setting | What It Does | Where to Find It |
|---|---|---|
| **POS Interface** | Choose Simple, Product Suggestion, or Quick Button layout | **Settings → Business Settings → POS Sale** |
| **Default Customer** | The customer used for walk-in sales | **Settings → Business Settings → POS Sale** |
| **Require Customer** | Force staff to select a customer for every sale | **Settings → Business Settings → POS Sale** |
| **Sale Prefix** | Prefix for sale invoice numbers (e.g., "INV") | **Settings → Business Settings → Prefixes** |
| **Enable Sales Order** | Controls the Sales Orders feature and the **Sales Order Quantity** shown beneath products on **Add Sale** for the selected location | **Settings → Business Settings → Sale** |
| **Enable Quotations** | Show/hide the Quotations feature | **Settings → Business Settings → Sale** |
| **Enable Shipping** | Show/hide shipping fields on sales | **Settings → Business Settings → Sale** |
| **Sale Price Tax** | Whether selling prices include tax or not | **Settings → Business Settings → Sale** |

---

## Common Questions

**Q: Can I edit a sale after it's been recorded?**
A: Yes, if your administrator has allowed it. Go to the sale and click **Actions → Edit**. Changes are only allowed within the number of days set in **Transaction Edit Days** setting.

**Q: How do I reprint a receipt?**
A: Go to the sale in the list, click **Actions → Print Invoice**. You can also use `Ctrl + P` on the POS right after a sale.

**Q: Can a customer pay with multiple methods?**
A: Yes! On the payment screen, add multiple payment rows — for example, part cash and part card.

**Q: What's the difference between POS and Direct Sale?**
A: POS is designed for fast counter sales with a visual interface. Direct Sale is a form-based option for detailed invoicing and complex transactions. Both record sales the same way.

---

## Tips & Best Practices

- 📌 Use the **POS screen** for quick retail sales and the **Direct Sale** for wholesale or invoice-based sales
- 📌 Open and close your **Cash Register** at the start and end of every shift
- 📌 Use **Quotations** to give customers price estimates before they commit
- 📌 Set up **keyboard shortcuts** to speed up POS operations
- 📌 Train your staff on the **POS screen** — it's designed to be quick and easy

---

## Mobile App Sales in Sales Lists

### Module Overview
The Sales list and POS Sales list can filter sales recorded through the Mobile App.

### Purpose of the Feature
This filter lets staff review app-created sales separately from other sales, including when the app is installed on multiple devices.

### User Access / Permissions
Users need permission to view the Sales list or POS Sales list they want to open.

### Step-by-Step Usage Instructions
1. Open **Sale → Sales** or **POS Sale → List Sells**.
2. Open **Report Filters**.
3. In **Sources**, select **Mobile App**.
4. Review the filtered results. Select **All** to remove the source filter.

### Field Descriptions

| Field | Type | Description |
|---|---|---|
| **Sources** | Dropdown | Select **Mobile App** to show API-created sales from all Mobile App installations. |

### Business Logic / Workflow
The filter groups API-created sales under one Mobile App source; it does not separate sales by device installation.

### Notes or Important Considerations
This source is intended for sales created through the Mobile App. Other integrations that create API sales should not use the same API-created flag if they need to be excluded from this filter.

## Select and reprint invoices

On the Sales index, use the row checkboxes to select the invoices you want to print. Selection does not open the sale details modal. Click **Reprint Invoices** in the bottom action area to send the selected invoices to the printer one by one in a single operation. Each invoice uses the same saved layout and invoice page styling as individual invoice printing, including sales without a public invoice link. Bulk invoices adapt to the selected paper width (including A5) so right-side totals remain visible. Successful reprint requests are recorded per invoice in the **Activity Log** report.

## Create delivery notes for selected invoices

When **Enable Delivery Notes** is on and the user has the **Create Delivery Note** permission, select final sales in the Sales list and click **Create Delivery Note** in the bottom action area. The system creates **one consolidated delivery note for the entire selection**, including invoices for different customers. It lists every source invoice and customer, and combines matching products into summed quantities on the printed note while retaining each invoice's delivery lines for traceability. All selected invoices must be eligible and have undelivered quantities; due or partially paid invoices require the existing approval or permission. The operation is atomic, so an invalid selection creates no note. Sale transaction records are not edited; held stock is updated using each source invoice's location. Successful note creation is recorded against each source invoice in the **Activity Log** report.

From **Sales → Delivery Notes**, open a note using its **View** action and select **Print** to open the HTML Crystal style preview. Use the preview toolbar to zoom or adjust text, then print the delivery note on A4. Each customer/delivery pair has a row number and appears on the same row; the right column shows delivery/address details without repeating the customer name or invoice number. Customer Info keeps the customer name and invoice number on one line and lists each invoice's assigned commission agents (using the configured labels) and value. Both columns use compact spacing, customer names match the invoice text size, the Customer Group label is regular weight, and empty-address placeholders are omitted.

The label used for Customer Group in Delivery Note details is configurable in **Business Settings → Merchant**. It defaults to **Customer Group**. Product names and delivered quantities print in regular weight while table headers remain emphasized.

## Return a delivery note

1. Open **Sales → Delivery Notes**. Find the original note with status **On the way** or **Completed**.
2. Select **Actions → Return Delivery Note**. The page shows the original invoice, the products dispatched, and the quantity still available to return. The action is available to staff who can view and create delivery notes.
3. Choose the **Return Date**, which defaults to today. Enter the quantities received back, add a reason if needed, and click **Save Return**. You can return the rest later.
4. Open the new return in **Delivery Notes** using **Actions → View**. Select **Print** for a copy that shows the selected date and references the original note.

Returned quantities still owed on the sale go back to held stock for redelivery and appear in **Held & Delivery History**. To refund the customer or reduce the invoice quantity, use **Sale Return**.

## Filter sales by commission agents

The Sales list Report Filters use the custom labels configured in **Business Settings → Sales** for **Sales Commission Agent** and **Sales Commission Agent 2**. When each agent field is enabled, its filter appears separately and matches only that corresponding agent assignment on the sale.

The **Sales Representative Report** uses the same custom labels and enabled settings in its Report Filters. Its two agent filters remain independent, so selecting an agent in one filter does not substitute for the other.
