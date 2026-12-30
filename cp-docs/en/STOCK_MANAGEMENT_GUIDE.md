# Stock Management — Adjustments & Transfers

Keeping your stock accurate is essential for a smooth-running business. This guide covers how to adjust your stock when things change and how to transfer products between your locations.

---

## What You'll Learn

- How to adjust stock levels (damaged, lost, or found items)
- How to transfer stock between locations
- How to check current stock levels
- How to set reorder alerts

---

## Stock Adjustments

Stock adjustments let you correct your stock when the physical count doesn't match the system — for example, when products are damaged, expired, lost, or found.

### How to Add a Stock Adjustment

1. Go to **Stock Adjustment → Add Stock Adjustment** from the left sidebar.
2. Choose the business location and adjustment type first. Check the reference and date. Changing location or type clears the rows and can leave an earlier recovery amount in place.
3. Enter at least two characters in product search. One match can be selected automatically. Choose one variation or **Group (All)** when offered. The group requests a row for each eligible variation still needed. Wait for loading and compare the rows with your list. Existing matches are normally skipped. Check for missing rows or changed values after a failed lookup.
4. For **Stock Adjustment**, verify each adjustment quantity and cost. For **Stock Take**, enter the actual count for every row. The difference is counted quantity minus on-hand quantity. For example, counting 7 against 10 gives −3. A default zero is not a physical count. Check the differences and any recovery amount.
5. Click **Save**.

📸 *[Screenshot: The Add Stock Adjustment form with products and quantities]*

> **Before loading rows** — If automatic stock reconciliation is enabled, loading an item can correct a stored balance that differs from its history, even before you click **Save**. Clearing the form does not reverse that correction.

---

### How to View Stock Adjustments

1. Go to **Stock Adjustment → List Stock Adjustments**.
2. View all adjustments with date, reference, location, and total amount.
3. Click **Actions → View** to see the full details of any adjustment.

📸 *[Screenshot: The stock adjustments list]*

---

## Monitor or cancel a stock reindex

Open **Notifications** and check the location and current item number. The percentage can remain unchanged while one item is being processed. If the job stays queued, ask an administrator to check the queue worker before requesting a second run.

Choose **Cancel** on the intended job and wait for **Cancelled**. A cancelled queued job cannot restart when a worker picks it up later. An interrupted item rolls back during processing. Earlier completed items remain in place. If a complete rebuild is required, start a fresh run once the first job has stopped. Check stock history and profit for the same location after completion.

## Check warehouse stock and transfers

1. In **Warehouses → Reports**, select a permitted warehouse. Compare **Stock Summary** with the stock list. Available quantity is physical quantity less reserved units.
2. Check the movement and transfer reports for the same period. A transfer is an issue at the source and a receipt at the destination. Check the direction of each adjustment.
3. To review expiring lots, choose the expiry period. The report considers remaining quantities from received lots.

In **Business Settings → Product**, configure the two tracking options independently, then save and reopen the relevant screen.

| Setting turned off | What disappears |
| --- | --- |
| Enable Product Expiry | Warehouse expiry report and the Expiry Date column on warehouse stock |
| Enable Lot Number | Lot Number on stock, movements, expiry reports and transfer creation, editing, detail views and printouts |

You can review expiry dates with lot numbers hidden when expiry tracking is enabled.

## Stock Transfers

If you have multiple business locations, you can transfer stock from one to another.

### How to Add a Stock Transfer

1. Go to **Stock Transfers → Add Stock Transfer** from the left sidebar.
2. Fill in:
   - **Location (From)** — Where the stock is coming from. The dropdown closes after you select a location, and **Product Search** becomes available.
   - **Location (To)** — The destination. Choose a location different from the source before saving.
   - **Transfer Date** — When the transfer happens
   - **Reference Number** — Auto-generated or enter your own
   - **Status**:
     - **In Transit** — Products are on the way
     - **Completed** — Products have arrived
     - **Pending** — Transfer is planned but not started
3. In **Search Products**, type at least two characters of a product name or SKU, then add the product. The form checks availability at **Location (From)**. If you change the source location, the product list clears so you can select products for the new source.
4. Enter the **Quantity** for each product.
5. Click **Save**.

📸 *[Screenshot: The Add Stock Transfer form showing from/to locations and products]*

> 💡 **Tip:** Use the **In Transit** status when products are being shipped between locations. Update to **Completed** when they arrive.

---

### How to View Stock Transfers

1. Go to **Stock Transfers → List Stock Transfers**.
2. View all transfers with source, destination, status, and date.
3. Click **Actions → View** to see details.
4. Click **Actions → Edit** to update the status.

📸 *[Screenshot: The stock transfer list with status indicators]*

---

## Checking Current Stock Levels

### Stock Report

1. Go to **Reports → Stock Report**.
2. You'll see every product with:
   - **Current Stock** — What's available now
   - **Total Purchased** — Total bought
   - **Total Sold** — Total sold
   - **Total Transferred** — Moved between locations
   - **Total Adjusted** — Stock adjustments
3. Use filters to narrow by location, category, brand, or unit.

📸 *[Screenshot: The Stock Report with filtering options]*

### Stock Value Report

1. Go to **Reports → Stock Value Report**.
2. See the total financial value of your current stock.
3. Useful for accounting and insurance purposes.

---

## Stock Alerts & Reorder Levels

### How to Set Reorder Levels

1. Edit any product (**Products → List Products → Edit**).
2. Find the **Alert Quantity** field.
3. Enter the minimum stock level (e.g., 10). When stock falls below this number, you'll get an alert.
4. Click **Update**.

### Where to See Stock Alerts

- **Dashboard** — The Stock Alerts section shows low-stock products
- **Reports → Stock Reorder Report** — A complete list of products below their reorder level

📸 *[Screenshot: The Stock Alerts section on the Dashboard]*

---

## Settings & Options

| Setting | What It Does | Where to Find It |
|---|---|---|
| **Stock Adjustment Prefix** | Prefix for adjustment reference numbers | **Settings → Business Settings → Prefixes** |
| **Stock Transfer Prefix** | Prefix for transfer reference numbers | **Settings → Business Settings → Prefixes** |
| **Enable Stock Expiry** | Track expiry dates on products | **Settings → Business Settings → Product** |
| **Allow Overselling** | Allow sales even when stock is zero | **Settings → Business Settings → Sale** |

---

## Common Questions

**Q: Can I adjust stock without affecting my accounts?**
A: Stock adjustments are recorded as a cost to your business. The value of the adjustment is tracked for accounting purposes.

**Q: What happens to the stock at the source location after a transfer?**
A: The stock is immediately reduced at the source location and increased at the destination when the transfer status is set to "Completed".

**Q: Can I undo a stock adjustment?**
A: You can't undo an adjustment, but you can create a new adjustment in the opposite direction (add stock if you previously removed it).

---

## Tips & Best Practices

- 📌 Do **regular stock counts** and use adjustments to keep the system accurate
- 📌 Always include a **reason** when making adjustments — it helps with auditing
- 📌 Use **stock transfers** instead of making separate adjustments at each location
- 📌 Set **reorder levels** for your most important products to avoid running out
- 📌 Review the **Stock Report** at least once a week
