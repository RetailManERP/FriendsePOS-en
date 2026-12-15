<?php

namespace Tests\Unit;

use App\PurchaseLine;
use PDO;
use PHPUnit\Framework\TestCase;

class PurchaseLineProfitCostTest extends TestCase
{
    public function test_pos_estimates_profit_from_latest_received_cost_at_the_till_location(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec("CREATE TABLE products (id INTEGER, business_id INTEGER);
            CREATE TABLE variations (id INTEGER, product_id INTEGER, default_purchase_price REAL);
            CREATE TABLE transactions (id INTEGER, business_id INTEGER, location_id INTEGER, type TEXT,
                status TEXT, transaction_date TEXT, deleted_at TEXT);
            CREATE TABLE purchase_lines (id INTEGER, transaction_id INTEGER, variation_id INTEGER,
                purchase_price REAL, purchase_price_inc_tax REAL, item_tax REAL, deleted_at TEXT);
            CREATE TABLE ledger_discount_lines (purchase_line_id INTEGER, amount REAL, deleted_at TEXT);
            INSERT INTO products VALUES (1, 7);
            INSERT INTO variations VALUES (10, 1, 3000);
            INSERT INTO transactions VALUES
                (1, 7, 1, 'purchase', 'received', '2026-12-02', NULL),
                (2, 7, 2, 'purchase', 'received', '2026-12-03', NULL),
                (3, 7, 1, 'purchase', 'pending', '2026-12-04', NULL),
                (4, 7, 1, 'purchase', 'received', '2026-12-01', NULL);
            INSERT INTO purchase_lines VALUES
                (1, 1, 10, 4100, 4100, 625.40, NULL),
                (2, 2, 10, 3500, 4130, 630, NULL),
                (3, 3, 10, 0, 0, 0, NULL),
                (4, 4, 10, 20, 20, 0, NULL),
                (5, 1, 10, 0, 0, 0, '2026-12-03');
            INSERT INTO ledger_discount_lines VALUES (2, 10, NULL)");

        $query = $db->prepare('SELECT ' . PurchaseLine::posProfitCostSql() .
            ' FROM variations JOIN products AS p ON p.id = variations.product_id');
        $query->execute([1]);
        $this->assertEqualsWithDelta(1822, 6250 - 953.40 - $query->fetchColumn(), 0.00001);
        $query->execute([2]);
        $this->assertEquals(3490, $query->fetchColumn());
        $query->execute([3]);
        $this->assertEquals(3000, $query->fetchColumn());
    }

    public function test_inclusive_and_exclusive_purchases_give_the_same_profit(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE purchase_lines (id INTEGER, purchase_price REAL, purchase_price_inc_tax REAL, item_tax REAL)');
        $db->exec('CREATE TABLE ledger_discount_lines (purchase_line_id INTEGER, amount REAL, deleted_at TEXT)');
        $db->exec('INSERT INTO purchase_lines VALUES
            (1, 2515.50, 2968.29, 452.79),
            (2, 2968.29, 2968.29, 452.79),
            (3, 2515.50, 2515.50, 0),
            (4, 2515.50, NULL, NULL)');

        $cost = PurchaseLine::discountedCostSql('pl');
        $sql = "SELECT (3000 - 457.60) - $cost AS profit FROM purchase_lines AS pl ORDER BY pl.id";
        foreach ($db->query($sql)->fetchAll(PDO::FETCH_COLUMN) as $profit) {
            $this->assertEqualsWithDelta(26.90, $profit, 0.00001);
        }

        $db->exec("INSERT INTO ledger_discount_lines VALUES (2, 5, NULL), (2, 2, NULL), (2, 10, '2026-01-01')");
        $profits = $db->query($sql)->fetchAll(PDO::FETCH_COLUMN);
        $this->assertEqualsWithDelta(26.90, $profits[0], 0.00001);
        $this->assertEqualsWithDelta(33.90, $profits[1], 0.00001);
    }
}
