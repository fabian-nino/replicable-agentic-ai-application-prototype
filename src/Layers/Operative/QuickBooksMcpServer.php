<?php declare(strict_types=1);

namespace App\Layers\Operative;

use Mcp\Capability\Attribute\McpTool;
use Mcp\Capability\Attribute\Schema;
use PDO;

class QuickBooksMcpServer
{
    private PDO $db;

    public function __construct()
    {
        $this->db = QuickBooksDatabaseConnector::connect();
    }

    #[McpTool(description: 'Creates a new invoice record from extracted data.')]
    public function createInvoice(
        string $txn_id,
        string $vendor_id,
        float $amount,
        #[Schema(format: 'date')]
        string $date,
        string $shipToAddressStreet,
        string $shipToAddressCity,
        string $shipToAddressState,
        string $shipToAddressPostalCode,
        string $shipToAddressCountry,
        string $billToAddressStreet,
        string $billToAddressCity,
        string $billToAddressState,
        string $billToAddressPostalCode,
        string $billToAddressCountry
    ): array
    {
        try {
            $date = new \DateTime($date);

            $stmt = $this->db->prepare("
                INSERT INTO qb_example_invoice 
                    (TxnID, Customer_ListID, TotalAmount, TimeCreated, ShipAddress_Addr2,
                     ShipAddress_City, ShipAddress_State, ShipAddress_Province, ShipAddress_PostalCode, 
                     BillAddress_Addr1, BillAddress_Addr2, BillAddress_City, BillAddress_State, 
                     BillAddress_Province, BillAddress_PostalCode) 
                VALUES (:txn_id, :vendor_id, :amount, :date, :ShipAddress_Addr2,
                     :ShipAddress_City, :ShipAddress_State, :ShipAddress_Province, :ShipAddress_PostalCode, 
                     :BillAddress_Addr1, :BillAddress_Addr2, :BillAddress_City, :BillAddress_State, 
                     :BillAddress_Province, :BillAddress_PostalCode)
            ");

            $stmt->execute([
                'txn_id' => $txn_id,
                'vendor_id' => $vendor_id,
                'amount' => $amount,
                'date' => $date->format('Y-m-d'),
                'ShipAddress_Addr2' => $shipToAddressStreet,
                'ShipAddress_City' => $shipToAddressCity,
                'ShipAddress_State' => $shipToAddressState,
                'ShipAddress_Province' => $shipToAddressState, // Map state to province
                'ShipAddress_PostalCode' => $shipToAddressPostalCode,
                'BillAddress_Addr1' => $billToAddressStreet,
                'BillAddress_Addr2' => '', // Provide an empty string to satisfy the 15 required parameters
                'BillAddress_City' => $billToAddressCity,
                'BillAddress_State' => $billToAddressState,
                'BillAddress_Province' => $billToAddressState, // Map state to province
                'BillAddress_PostalCode' => $billToAddressPostalCode,
            ]);

            return [
                'status' => 'SUCCESS',
                'id' => $this->db->lastInsertId(),
                'TxnID' => $txn_id,
                'compensation_action' => json_encode([
                    'target_system' => 'quickbooks',
                    'action_type' => 'DELETE_INVOICE',
                    'compensator_tool' => 'deleteInvoice',
                    'compensator_payload' => ['txn_id' => $txn_id],
                ], JSON_THROW_ON_ERROR),
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'FAILED',
                'error' => "Database Rejection: " . $e->getMessage() . "."
            ];
        }
    }

    #[McpTool(description: 'Deletes an invoice by its Transaction ID for compensation workflows.')]
    public function deleteInvoice(string $txn_id): array
    {
        $stmt = $this->db->prepare('DELETE FROM qb_example_invoice WHERE TxnID = :txn_id');
        $stmt->execute(['txn_id' => $txn_id]);

        return [
            'status' => 'SUCCESS',
            'TxnID' => $txn_id,
            'deleted_count' => $stmt->rowCount(),
        ];
    }

    #[McpTool(description: 'Retrieves an invoice by its Transaction ID.')]
    public function getInvoice(string $txn_id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM qb_example_invoice WHERE TxnID = :txn_id LIMIT 1");
        $stmt->execute(['txn_id' => $txn_id]);
        $result = $stmt->fetch();

        return $result ?: null;
    }

    #[McpTool(description: 'Retrieves all invoices from the database by date, customer, or all. It can sort by date (ASC, DESC) and total amount (ASC, DESC).')]
    public function getInvoices(
        #[Schema(format: 'date')]
        ?string $date = null,
        ?string $customer = null,
        ?string $sortByDate = null,
        ?string $sortByAmount = null,
        bool    $all = true
    ): ?array
    {
        try {
            if ($date) {
                $date = new \DateTime($date);
                $date = $date->format('Y-m-d');
            }

            $params = null;

            $query = "SELECT * FROM qb_example_invoice WHERE 1";

            if ($customer) {
                if (!is_array($params)) $params = [];
                $params = [
                    'customer' => $customer,
                ];

                $query .= " AND Customer_ListID = :customer";
            }

            if ($date) {
                if (!is_array($params)) $params = [];
                $params = [
                    'date' => $date,
                ];

                $query .= " AND TimeCreated = :date";
            }

            $sortOrder = [];

            if ($sortByAmount) {
                $sortDirection = $sortByAmount === 'ASC' ? 'ASC' : 'DESC';
                $sortOrder[] = "TotalAmount $sortDirection";
            }

            if ($sortByDate) {
                $sortDirection = $sortByDate === 'ASC' ? 'ASC' : 'DESC';
                $sortOrder[] = "TimeCreated $sortDirection";
            }

            if ($sortByAmount || $sortByDate) {
                $query .= " ORDER BY " . join(', ', $sortOrder);
            }

            $stmt = $this->db->prepare($query);

            $stmt->execute($params);

            $result = $stmt->fetchAll();

            return $result ?: null;
        } catch (\Throwable $e) {
            return [
                'status' => 'FAILED',
                'error' => "Database Rejection: " . $e->getMessage() . "."
            ];
        }
    }

    #[McpTool(description: 'Creates a new customer record.')]
    public function createCustomer(string $list_id, string $name, string $company_name, string $email): array
    {
        $stmt = $this->db->prepare("
            INSERT INTO qb_example_customer (ListID, Name, CompanyName, Email, TimeCreated) 
            VALUES (:list_id, :name, :company, :email, :time_created)
        ");

        $stmt->execute([
            'list_id' => $list_id,
            'name' => $name,
            'company' => $company_name,
            'email' => $email,
            'time_created' => date('Y-m-d H:i:s'),
        ]);

        return [
            'status' => 'SUCCESS',
            'ListID' => $list_id,
            'compensation_action' => json_encode([
                'target_system' => 'quickbooks',
                'action_type' => 'DELETE_CUSTOMER',
                'compensator_tool' => 'deleteCustomer',
                'compensator_payload' => ['list_id' => $list_id],
            ], JSON_THROW_ON_ERROR),
        ];
    }

    #[McpTool(description: 'Retrieves a customer by their List ID.')]
    public function getCustomer(string $list_id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM qb_example_customer WHERE ListID = :list_id LIMIT 1");
        $stmt->execute(['list_id' => $list_id]);
        $result = $stmt->fetch();

        return $result ?: null;
    }

    #[McpTool(description: 'Deletes a customer by List ID for compensation workflows.')]
    public function deleteCustomer(string $list_id): array
    {
        $stmt = $this->db->prepare('DELETE FROM qb_example_customer WHERE ListID = :list_id');
        $stmt->execute(['list_id' => $list_id]);

        return [
            'status' => 'SUCCESS',
            'ListID' => $list_id,
            'deleted_count' => $stmt->rowCount(),
        ];
    }

    #[McpTool(description: 'Creates a new item record.')]
    public function createItem(string $list_id, string $name, float $sales_price, string $type = 'Inventory'): array
    {
        $stmt = $this->db->prepare("
            INSERT INTO qb_example_item (ListID, Name, SalesPrice, Type, TimeCreated) 
            VALUES (:list_id, :name, :price, :type, :time_created)
        ");

        $stmt->execute([
            'list_id' => $list_id,
            'name' => $name,
            'price' => $sales_price,
            'type' => $type,
            'time_created' => date('Y-m-d H:i:s'),
        ]);

        return [
            'status' => 'SUCCESS',
            'ListID' => $list_id,
            'compensation_action' => json_encode([
                'target_system' => 'quickbooks',
                'action_type' => 'DELETE_ITEM',
                'compensator_tool' => 'deleteItem',
                'compensator_payload' => ['list_id' => $list_id],
            ], JSON_THROW_ON_ERROR),
        ];
    }

    #[McpTool(description: 'Retrieves an item by its List ID.')]
    public function getItem(string $list_id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM qb_example_item WHERE ListID = :list_id LIMIT 1");
        $stmt->execute(['list_id' => $list_id]);
        $result = $stmt->fetch();

        return $result ?: null;
    }

    #[McpTool(description: 'Deletes an item by List ID for compensation workflows.')]
    public function deleteItem(string $list_id): array
    {
        $stmt = $this->db->prepare('DELETE FROM qb_example_item WHERE ListID = :list_id');
        $stmt->execute(['list_id' => $list_id]);

        return [
            'status' => 'SUCCESS',
            'ListID' => $list_id,
            'deleted_count' => $stmt->rowCount(),
        ];
    }

}
