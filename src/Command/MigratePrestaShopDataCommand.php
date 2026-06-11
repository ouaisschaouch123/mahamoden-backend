<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:migrate-prestashop',
    description: 'Migrate data from PrestaShop database to Symfony database',
)]
class MigratePrestaShopDataCommand extends Command
{
    public function __construct(
        private EntityManagerInterface $em,
        private Connection $connection,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('PrestaShop → Symfony Migration');

        $pdo = new \PDO(
            'mysql:host=127.0.0.1;dbname=mahamoqhamdi;charset=utf8mb4',
            'root',
            ''
        );
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

        $conn = $this->connection;

        // ─── 1. CARRIERS ───
        $io->section('1. Migrating Carriers...');
        $carriers = $pdo->query("
    SELECT c.id_carrier, c.name, c.max_weight, c.active, c.deleted
    FROM ps_carrier c
    WHERE c.deleted = 0
")->fetchAll(\PDO::FETCH_ASSOC);

        $carrierMap = [];
        foreach ($carriers as $row) {
            $conn->executeStatement("
                INSERT INTO carrier (name, max_weight, price, active)
                VALUES (?, ?, 0, ?)
                ON DUPLICATE KEY UPDATE name = VALUES(name)
            ", [
                $row['name'] ?? 'Carrier ' . $row['id_carrier'],
                $row['max_weight'] ?? 0,
                (int)($row['active'] ?? 0),
            ]);
            $carrierMap[$row['id_carrier']] = $conn->lastInsertId();
        }
        $io->success(count($carriers) . ' carriers migrated.');

        // ─── 2. CATEGORIES ───
        $io->section('2. Migrating Categories...');
        $categories = $pdo->query("
            SELECT c.id_category, c.id_parent, cl.name, c.active, c.position
            FROM ps_category c
            LEFT JOIN ps_category_lang cl ON cl.id_category = c.id_category AND cl.id_lang = 1
            WHERE c.id_category > 1
            ORDER BY c.id_parent ASC
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $categoryMap = [];
        foreach ($categories as $row) {
            $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $row['name'] ?? 'category-' . $row['id_category']));
            $conn->executeStatement("
                INSERT INTO category (name, slug, active, position)
                VALUES (?, ?, ?, ?)
            ", [
                $row['name'] ?? 'Category ' . $row['id_category'],
                $slug,
                (int)($row['active'] ?? 0),
                $row['position'] ?? 0,
            ]);
            $categoryMap[$row['id_category']] = $conn->lastInsertId();
        }
        // Update parent_id
        foreach ($categories as $row) {
            if ($row['id_parent'] > 1 && isset($categoryMap[$row['id_parent']])) {
                $conn->executeStatement("
                    UPDATE category SET parent_id = ? WHERE id = ?
                ", [$categoryMap[$row['id_parent']], $categoryMap[$row['id_category']]]);
            }
        }
        $io->success(count($categories) . ' categories migrated.');

        // ─── 3. PRODUCTS ───
        $io->section('3. Migrating Products...');
        $products = $pdo->query("
            SELECT p.id_product, p.id_category_default, pl.name, pl.description,
                   p.price, p.quantity, p.active, p.date_add
            FROM ps_product p
            LEFT JOIN ps_product_lang pl ON pl.id_product = p.id_product AND pl.id_lang = 1
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $productMap = [];
        foreach ($products as $row) {
            $catId = $categoryMap[$row['id_category_default']] ?? null;
            $conn->executeStatement("
                INSERT INTO product (name, description, price, price_sale, color, stock_quantity, active, created_at, category_id)
                VALUES (?, ?, ?, NULL, NULL, ?, ?, ?, ?)
            ", [
                $row['name'] ?? 'Product ' . $row['id_product'],
                $row['description'] ?? '',
                $row['price'] ?? 0,
                $row['quantity'] ?? 0,
                (int)($row['active'] ?? 0),
                $row['date_add'] ?? date('Y-m-d H:i:s'),
                $catId,
            ]);
            $productMap[$row['id_product']] = $conn->lastInsertId();
        }
        $io->success(count($products) . ' products migrated.');

        // ─── 4. PRODUCT ATTRIBUTES ───
        $io->section('4. Migrating Product Attributes...');
        $attributes = $pdo->query("
            SELECT pa.id_product_attribute, pa.id_product, al.name as attr_name,
                   agl.name as group_name, pa.price, pa.quantity
            FROM ps_product_attribute pa
            LEFT JOIN ps_product_attribute_combination pac ON pac.id_product_attribute = pa.id_product_attribute
            LEFT JOIN ps_attribute a ON a.id_attribute = pac.id_attribute
            LEFT JOIN ps_attribute_lang al ON al.id_attribute = a.id_attribute AND al.id_lang = 1
            LEFT JOIN ps_attribute_group_lang agl ON agl.id_attribute_group = a.id_attribute_group AND agl.id_lang = 1
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $attributeMap = [];
        foreach ($attributes as $row) {
            if (!isset($productMap[$row['id_product']])) continue;
            $conn->executeStatement("
                INSERT INTO product_attribute (name, value, price_impact, quantity, product_id)
                VALUES (?, ?, ?, ?, ?)
            ", [
                $row['group_name'] ?? 'Attribute',
                $row['attr_name'] ?? '',
                $row['price'] ?? 0,
                $row['quantity'] ?? 0,
                $productMap[$row['id_product']],
            ]);
            $attributeMap[$row['id_product_attribute']] = $conn->lastInsertId();
        }
        $io->success(count($attributes) . ' product attributes migrated.');

        // ─── 5. USERS ───
        $io->section('5. Migrating Users...');
        $customers = $pdo->query("
            SELECT id_customer, email, passwd, firstname, lastname,
                   birthday, newsletter, active, date_add, date_upd
            FROM ps_customer
            WHERE deleted = 0
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $userMap = [];
        foreach ($customers as $row) {
            $conn->executeStatement("
                INSERT INTO user (email, password, firstname, lastname, birthday, role, newsletter, active, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, 'ROLE_USER', ?, ?, ?, ?)
            ", [
                $row['email'],
                $row['passwd'],
                $row['firstname'],
                $row['lastname'],
                ($row['birthday'] && $row['birthday'] !== '0000-00-00') ? $row['birthday'] : null,
                (int)($row['newsletter'] ?? 0),
                (int)($row['active'] ?? 0),
                $row['date_add'],
                $row['date_upd'],
            ]);
            $userMap[$row['id_customer']] = $conn->lastInsertId();
        }
        $io->success(count($customers) . ' users migrated.');

        // ─── 6. NEWSLETTER SUBSCRIBERS ───
        $io->section('6. Migrating Newsletter Subscribers...');
        $count = 0;
        foreach ($customers as $row) {
            if ($row['newsletter'] && isset($userMap[$row['id_customer']])) {
                $conn->executeStatement("
                    INSERT INTO newsletter_subscriber (email, active, subscribed_at, user_id)
                    VALUES (?, 1, ?, ?)
                ", [
                    $row['email'],
                    $row['date_add'],
                    $userMap[$row['id_customer']],
                ]);
                $count++;
            }
        }
        $io->success($count . ' newsletter subscribers migrated.');

        // ─── 7. ADDRESSES ───
        $io->section('7. Migrating Addresses...');
        $addresses = $pdo->query("
            SELECT a.id_address, a.id_customer, a.firstname, a.lastname,
                   a.address1, a.address2, a.city, a.postcode, a.phone, a.deleted
            FROM ps_address a
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $addressMap = [];
        foreach ($addresses as $row) {
            if (!isset($userMap[$row['id_customer']])) continue;
            $conn->executeStatement("
                INSERT INTO address (firstname, lastname, address1, address2, city, postcode, phone, deleted, user_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ", [
                $row['firstname'],
                $row['lastname'],
                $row['address1'],
                $row['address2'] ?? null,
                $row['city'],
                $row['postcode'],
                $row['phone'] ?? null,
                (int)($row['deleted'] ?? 0),
                $userMap[$row['id_customer']],
            ]);
            $addressMap[$row['id_address']] = $conn->lastInsertId();
        }
        $io->success(count($addresses) . ' addresses migrated.');

        // ─── 8. ORDERS ───
        $io->section('8. Migrating Orders...');
        $orders = $pdo->query("
            SELECT id_order, id_customer, id_carrier, id_address_delivery,
                   current_state, total_paid, date_add
            FROM ps_orders
        ")->fetchAll(\PDO::FETCH_ASSOC);

        $orderMap = [];
        foreach ($orders as $row) {
            if (!isset($userMap[$row['id_customer']])) continue;
            $carrierId = $carrierMap[$row['id_carrier']] ?? null;
            $addressId = $addressMap[$row['id_address_delivery']] ?? null;
            $conn->executeStatement("
                INSERT INTO customer_order (status, total_paid, discount, currency, created_at, user_id, carrier_id, address_id, coupon_id)
                VALUES (?, ?, 0, 'EUR', ?, ?, ?, ?, NULL)
            ", [
                'pending',
                $row['total_paid'],
                $row['date_add'],
                $userMap[$row['id_customer']],
                $carrierId,
                $addressId,
            ]);
            $orderMap[$row['id_order']] = $conn->lastInsertId();
        }
        $io->success(count($orders) . ' orders migrated.');

        // ─── 9. ORDER ITEMS ───
        $io->section('9. Migrating Order Items...');
       $orderDetails = $pdo->query("
    SELECT id_order_detail, id_order, product_id, product_attribute_id,
           product_name, product_quantity, unit_price_tax_incl
    FROM ps_order_detail
")->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($orderDetails as $row) {
    if (!isset($orderMap[$row['id_order']])) continue;
    $productId = $productMap[$row['product_id']] ?? null;
    if (!$productId) continue;
            $attributeId = $attributeMap[$row['product_attribute_id']] ?? null;
            $conn->executeStatement("
                INSERT INTO order_item (quantity, unit_price, product_name, customer_order_id, product_id, product_attribute_id)
                VALUES (?, ?, ?, ?, ?, ?)
            ", [
                $row['product_quantity'],
                $row['unit_price_tax_incl'],
                $row['product_name'],
                $orderMap[$row['id_order']],
                $productId,
                $attributeId,
            ]);
        }
        $io->success(count($orderDetails) . ' order items migrated.');

        // ─── 10. REVIEWS ───
        $io->section('10. Migrating Reviews...');
        try {
            $reviews = $pdo->query("
                SELECT id_product_comment, id_product, id_customer,
                       title, content, grade, validate, date_add
                FROM ps_ddproduct_comment
                WHERE deleted = 0
            ")->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($reviews as $row) {
                if (!isset($productMap[$row['id_product']])) continue;
                if (!isset($userMap[$row['id_customer']])) continue;
                $conn->executeStatement("
                    INSERT INTO review (title, content, grade, validated, created_at, product_id, user_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ", [
                    $row['title'] ?? '',
                    $row['content'] ?? '',
                    min(5, max(1, (int)$row['grade'])),
                    (bool)$row['validate'],
                    $row['date_add'],
                    $productMap[$row['id_product']],
                    $userMap[$row['id_customer']],
                ]);
            }
            $io->success(count($reviews) . ' reviews migrated.');
        } catch (\Exception $e) {
            $io->warning('Reviews skipped: ' . $e->getMessage());
        }

        // ─── 11. WISHLISTS ───
        $io->section('11. Migrating Wishlists...');
        try {
            $wishlists = $pdo->query("
                SELECT id_wishlist, id_customer, name, date_upd
                FROM ps_wishlist
            ")->fetchAll(\PDO::FETCH_ASSOC);

            $wishlistMap = [];
            foreach ($wishlists as $row) {
                if (!isset($userMap[$row['id_customer']])) continue;
                $conn->executeStatement("
                    INSERT INTO wishlist (name, created_at, user_id)
                    VALUES (?, ?, ?)
                ", [
                    $row['name'] ?? 'My Wishlist',
                    $row['date_upd'],
                    $userMap[$row['id_customer']],
                ]);
                $wishlistMap[$row['id_wishlist']] = $conn->lastInsertId();
            }

            $wishlistProducts = $pdo->query("
                SELECT id_wishlist, id_product, id_product_attribute, quantity
                FROM ps_wishlist_product
            ")->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($wishlistProducts as $row) {
                if (!isset($wishlistMap[$row['id_wishlist']])) continue;
                if (!isset($productMap[$row['id_product']])) continue;
                $conn->executeStatement("
                    INSERT INTO wishlist_item (quantity, wishlist_id, product_id, product_attribute_id)
                    VALUES (?, ?, ?, ?)
                ", [
                    $row['quantity'] ?? 1,
                    $wishlistMap[$row['id_wishlist']],
                    $productMap[$row['id_product']],
                    $attributeMap[$row['id_product_attribute']] ?? null,
                ]);
            }
            $io->success(count($wishlists) . ' wishlists migrated.');
        } catch (\Exception $e) {
            $io->warning('Wishlists skipped: ' . $e->getMessage());
        }

        $io->success('✅ Migration completed successfully!');
        return Command::SUCCESS;
    }
}
