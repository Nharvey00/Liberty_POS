# Liberty POS — Multi-Branch Database Architecture & Implementation Blueprint

> **Target Branches:**
> 1. **Liberty Branch** (Central / Mother Branch)
> 2. **Bangkal Branch**
> 3. **Catalunan Grande Branch**
>
> **Staff Roles:** 3-Tier Hierarchy (Level 1: Cashier, Level 2: Manager, Level 3: Owner / Admin)

---

## 1. Executive Summary & Core Architectural Shift

In the current single-store implementation, the `products` table directly tracks physical quantities (`stock_quantity` for filled cylinders and `empty_quantity` for empty shells). In a multi-branch LPG retail and delivery setup, this model must be redesigned:

1. **Central Catalog vs. Distributed Physical Inventory:** Product specifications (SKU, brand, base refill price, new cylinder price, tare weight, standard capacity) are defined centrally once. Physical stock (filled cylinders, empty metal shells, reorder thresholds) is partitioned per branch.
2. **Two-Phase Inter-Branch Stock Transfers ("In-Transit" Handshake):** Moving LPG tanks across Davao City (e.g., from Liberty Branch to Bangkal Branch) involves logistics. Deducting from Branch A and immediately adding to Branch B in a single instant creates blind spots for road theft, lost tanks, or valve damage during transit. The system implements a **Dispatched $\rightarrow$ In Transit $\rightarrow$ Received** workflow with discrepancy tracking.
3. **Universal Customer Credit & Centralized Statements:** Commercial and corporate accounts (e.g., Coca-Cola, bakeries, restaurants) order across different branches. Customer accounts and credit lines remain global, but sales, payments, and ledger movements record the specific branch of origin.

---

## 2. Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    BRANCHES ||--o{ USERS : "assigned_to"
    BRANCHES ||--o{ BRANCH_INVENTORY : "holds_physical_stock"
    PRODUCTS ||--o{ BRANCH_INVENTORY : "stocked_as"
    BRANCHES ||--o{ ORDERS : "originates_sales"
    BRANCHES ||--o{ STOCK_INS : "receives_deliveries"
    BRANCHES ||--o{ STOCK_OUTS : "records_deductions"
    BRANCHES ||--o{ INVENTORY_MOVEMENTS : "audited_in_ledger"
    BRANCHES ||--o{ STOCK_TRANSFERS : "source_branch"
    BRANCHES ||--o{ STOCK_TRANSFERS : "destination_branch"
    STOCK_TRANSFERS ||--o{ STOCK_TRANSFER_ITEMS : "contains"
    PRODUCTS ||--o{ STOCK_TRANSFER_ITEMS : "transferred_item"
    CUSTOMERS ||--o{ ORDERS : "places"
    CUSTOMERS ||--o{ CREDIT_ACCOUNTS : "owns"
    CREDIT_ACCOUNTS ||--o{ CREDIT_LEDGERS : "records_balance"
    BRANCHES ||--o{ CREDIT_LEDGERS : "transacted_at"
```

---

## 3. Database Schema Specifications

### 3.1. `branches` Table (New)
Defines each store location, address, contact details, and a unique 3-letter branch code used for document serials and invoice prefixes.

```sql
CREATE TABLE branches (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL,              -- 'Liberty Branch', 'Bangkal Branch', 'Catalunan Grande Branch'
    code VARCHAR(10) NOT NULL UNIQUE,        -- 'LIB', 'BNG', 'CTG'
    address TEXT NULL,
    contact_number VARCHAR(30) NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
);
```

> [!NOTE]
> **Branch Code Prefixing:** Using `LIB`, `BNG`, and `CTG` enables clear audit references across branches:
> - Liberty Invoices: `INV-LIB-2026-00001`
> - Bangkal Invoices: `INV-BNG-2026-00001`
> - Catalunan Grande Invoices: `INV-CTG-2026-00001`
> - Transfer Manifest: `TRF-LIB-BNG-2026-0012`

---

### 3.2. `branch_inventory` Table (New)
Decouples catalog definition from physical quantities. Each branch maintains independent counts for filled tanks, empty metal shells, and minimum restock thresholds.

```sql
CREATE TABLE branch_inventory (
    id BIGSERIAL PRIMARY KEY,
    branch_id BIGINT NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
    product_id BIGINT NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    stock_quantity INT NOT NULL DEFAULT 0,    -- Gas-filled cylinders or retail accessory units on hand
    empty_quantity INT NOT NULL DEFAULT 0,    -- Empty metal shells physically held at this branch
    reorder_level INT NOT NULL DEFAULT 5,     -- Branch-specific low-stock alert threshold
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_branch_product UNIQUE (branch_id, product_id)
);

CREATE INDEX idx_branch_inventory_lookup ON branch_inventory(branch_id, product_id);
```

> [!IMPORTANT]
> **Why `uq_branch_product` is required:**
> Enforces exactly one inventory row per product per branch. Eliminates duplicate inventory lines and race conditions during high-volume checkouts.

---

### 3.3. `stock_transfers` & `stock_transfer_items` Tables (New)
Implements an accountable two-phase dispatch and receipt protocol for inter-branch stock logistics.

```sql
CREATE TABLE stock_transfers (
    id BIGSERIAL PRIMARY KEY,
    transfer_number VARCHAR(100) NOT NULL UNIQUE,      -- e.g. TRF-LIB-BNG-2026-0001
    from_branch_id BIGINT NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
    to_branch_id BIGINT NOT NULL REFERENCES branches(id) ON DELETE RESTRICT,
    
    -- Lifecycle Status
    status VARCHAR(30) NOT NULL DEFAULT 'pending', 
    -- 'pending', 'in_transit', 'completed', 'discrepancy', 'cancelled'

    -- Personnel & Driver Accountability
    initiated_by BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    received_by BIGINT NULL REFERENCES users(id) ON DELETE RESTRICT,
    driver_name VARCHAR(120) NULL,
    vehicle_plate VARCHAR(30) NULL,
    
    -- Timestamps
    dispatched_at TIMESTAMP WITH TIME ZONE NULL,
    received_at TIMESTAMP WITH TIME ZONE NULL,
    
    notes TEXT NULL,
    discrepancy_notes TEXT NULL,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    
    CONSTRAINT chk_different_branches CHECK (from_branch_id <> to_branch_id)
);

CREATE TABLE stock_transfer_items (
    id BIGSERIAL PRIMARY KEY,
    stock_transfer_id BIGINT NOT NULL REFERENCES stock_transfers(id) ON DELETE CASCADE,
    product_id BIGINT NOT NULL REFERENCES products(id) ON DELETE RESTRICT,
    
    -- Sent from Source Branch
    filled_quantity_sent INT NOT NULL DEFAULT 0,
    empty_quantity_sent INT NOT NULL DEFAULT 0,
    
    -- Acknowledged at Destination Branch
    filled_quantity_received INT NOT NULL DEFAULT 0,
    empty_quantity_received INT NOT NULL DEFAULT 0,
    
    created_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP
);
```

#### The Two-Phase Handshake Workflow

```
[Branch A: Dispatcher]
        │
        ▼ 1. Initiate Transfer
Deduct stock_quantity / empty_quantity from Branch A branch_inventory
Set status = 'in_transit'
        │
        ▼ 2. Delivery Driver in Transit across Davao
Tanks are neither at Branch A nor Branch B.
Audited under transfer_number (e.g. TRF-LIB-BNG-0001).
        │
        ▼ 3. Arrival at Branch B
Branch B Manager inspects physical counts:
├── Case A: Exact Match (20 sent == 20 received)
│     └── Increase Branch B branch_inventory. Set status = 'completed'.
└── Case B: Discrepancy (20 sent, 19 received, 1 damaged valve)
      └── Increase Branch B by 19. Set status = 'discrepancy'.
          Log discrepancy_notes and flag incident for Owner review.
```

---

### 3.4. Branch-Scoping Column Additions to Existing Tables

To partition daily operations by branch while preserving historical data, add `branch_id` foreign keys to transactional tables:

| Table | Added Column | Constraints & Purpose |
| :--- | :--- | :--- |
| **`users`** | `branch_id BIGINT NULL REFERENCES branches(id)` | Sets the default home branch. Level 1 & 2 staff are locked to this branch. Level 3 (Owner) uses `NULL` or dynamic branch selection. |
| **`orders`** | `branch_id BIGINT NOT NULL REFERENCES branches(id)` | Attributes every sales transaction, discount, and cashier shift to the specific store terminal. |
| **`stock_ins`** | `branch_id BIGINT NOT NULL REFERENCES branches(id)` | Records direct refinery/distributor deliveries (e.g., Petron or Solane truck unloading at Catalunan Grande). |
| **`stock_outs`** | `branch_id BIGINT NOT NULL REFERENCES branches(id)` | Records store-level tank scrap, leakages, or condemned shells. |
| **`inventory_movements`** | `branch_id BIGINT NOT NULL REFERENCES branches(id)` | Keeps the append-only inventory ledger strictly reconciled per branch location. |
| **`tank_loans`** | `branch_id BIGINT NOT NULL REFERENCES branches(id)` | Records which store loaned out the empty or filled shell. |
| **`credit_ledgers`** | `branch_id BIGINT NOT NULL REFERENCES branches(id)` | Identifies which branch issued the credit sale or physically received the payment. |

---

## 4. Centralized vs. Branch-Scoped Domain Decisions

### 4.1. Centralized Entities (Shared Across All 3 Branches)
- **`products` Table:**
  - One master record for "11kg LPG Cylinder", "22kg LPG Cylinder", "POL Valve", "LPG Regulator w/ Hose".
  - Maintains product categorization (`standard_capacity_kg`, `new_cylinder_price`, SKU).
- **`customers` & `credit_accounts` Tables:**
  - A customer (e.g., commercial account or walk-in) is registered once.
  - Credit limit and total outstanding balance are tracked globally.
  - **Business Benefit:** A client who buys gas on credit at Bangkal Branch can settle their payment at Liberty Branch. The payment clears their debt globally while recording which cashier and branch handled the cash.

### 4.2. Branch-Scoped Entities (Strictly Partitioned)
- **Physical Stock (`branch_inventory`):** Each branch owns its physical counts.
- **Cash Drawer & Daily Sales:** Cashier registers, order invoices, and void logs operate independently per store.
- **Stock Movements & Stock Deliveries:** Supplier deliveries and write-offs are localized.

---

## 5. Staff Roles & Multi-Branch Permission Matrix

The existing **3-tier role model** maps cleanly into multi-branch operations:

```
Level 1: Cashier (Branch-Locked Terminal Operator)
Level 2: Manager (Branch Operations, Supplier Stock-In, Inter-Branch Transfer Dispatch & Receipt)
Level 3: Owner   (Global Consolidated View, Branch Switcher, System Configuration)
```

| Action / Feature | Level 1: Cashier | Level 2: Manager | Level 3: Owner / Admin |
| :--- | :---: | :---: | :---: |
| **POS Sales & Checkout** | Local branch only | Local branch only | Any branch (selectable) |
| **View Inventory Stock** | Local branch only | Local branch only | Consolidated + Per-Branch |
| **Supplier Delivery (Stock In)** | ✕ | Local branch | All branches |
| **Condemn / Write-Off (Stock Out)** | ✕ | Local branch | All branches |
| **Initiate Outgoing Transfer** | ✕ | ✓ (From assigned branch) | ✓ (Between any branches) |
| **Receive & Accept Incoming Transfer** | ✕ | ✓ (To assigned branch) | ✓ (To any branch) |
| **Resolve Transfer Discrepancy** | ✕ | ✕ | ✓ (Approval required) |
| **Receive Customer Credit Payment** | ✓ (Local terminal) | ✓ (Local terminal) | ✓ (Any terminal) |
| **Branch Reports & Daily Summaries** | Own register only | Branch-wide | Consolidated & All Branches |
| **User & Staff Management** | ✕ | ✕ | ✓ |

---

## 6. Zero-Downtime Migration & Data Rollout Strategy

To upgrade a production PostgreSQL/Supabase database safely without interrupting business operations:

### Phase 1: Pre-populate Branches & Schema Structure
1. Execute migration creating `branches`:
   ```sql
   INSERT INTO branches (id, name, code, is_active) VALUES
       (1, 'Liberty Branch', 'LIB', true),
       (2, 'Bangkal Branch', 'BNG', true),
       (3, 'Catalunan Grande Branch', 'CTG', true);
   ```
2. Create `branch_inventory`, `stock_transfers`, and `stock_transfer_items`.
3. Add nullable `branch_id` columns to `users`, `orders`, `stock_ins`, `stock_outs`, `inventory_movements`, `tank_loans`, and `credit_ledgers`.

### Phase 2: Historical Data Backfill & Inventory Transfer
1. Set existing operational records to `branch_id = 1` (Liberty Branch):
   ```sql
   UPDATE users SET branch_id = 1 WHERE branch_id IS NULL;
   UPDATE orders SET branch_id = 1 WHERE branch_id IS NULL;
   UPDATE stock_ins SET branch_id = 1 WHERE branch_id IS NULL;
   UPDATE stock_outs SET branch_id = 1 WHERE branch_id IS NULL;
   UPDATE inventory_movements SET branch_id = 1 WHERE branch_id IS NULL;
   UPDATE tank_loans SET branch_id = 1 WHERE branch_id IS NULL;
   UPDATE credit_ledgers SET branch_id = 1 WHERE branch_id IS NULL;
   ```
2. Migrate existing product stock quantities into `branch_inventory` for Liberty Branch (`branch_id = 1`):
   ```sql
   INSERT INTO branch_inventory (branch_id, product_id, stock_quantity, empty_quantity, reorder_level, created_at, updated_at)
   SELECT 1, id, stock_quantity, empty_quantity, COALESCE(reorder_level, 5), NOW(), NOW()
   FROM products;
   ```
3. Initialize inventory rows for Bangkal (`branch_id = 2`) and Catalunan Grande (`branch_id = 3`) with zero stock:
   ```sql
   INSERT INTO branch_inventory (branch_id, product_id, stock_quantity, empty_quantity, reorder_level, created_at, updated_at)
   SELECT 2, id, 0, 0, 5, NOW(), NOW() FROM products;

   INSERT INTO branch_inventory (branch_id, product_id, stock_quantity, empty_quantity, reorder_level, created_at, updated_at)
   SELECT 3, id, 0, 0, 5, NOW(), NOW() FROM products;
   ```
4. Alter `branch_id` columns on transactional tables from `NULL` to `NOT NULL`.

### Phase 3: Application Code Adaptation
1. **Global Branch Middleware / Context:**
   - Cashiers & Managers: Session automatically sets `active_branch_id = Auth::user()->branch_id`.
   - Owners: Session reads `active_branch_id` from a navigation dropdown switcher or allows "All Branches" mode.
2. **Controller Query Scopes:**
   - Scope `Product::withBranchStock($branchId)` in `PosController` and `ProductController`.
   - Update `InventoryLedgerService::recordMovement(...)` to require and store `branch_id`.
3. **Stock Transfer UI Module:**
   - Create `StockTransferController` with actions: `index`, `create`, `store` (dispatched), `receive` (acknowledged), and `printManifest`.
