<?php declare(strict_types=1);

namespace App\Layers\Operative;

use App\Attribute\McpClient;
use App\Interfaces\ValidationInterface;
use App\Layers\Operative\AbstractMcpClient;
use App\Layers\Saga\Validation\SemanticRule;
use App\Layers\Saga\Validation\SemanticRulesCollection;
use App\Layers\Saga\Validation\SyntaxRule;
use App\Layers\Saga\Validation\SyntaxRulesCollection;
use App\Layers\Saga\Validation\Validation;

#[McpClient(
    name: "quickbooks-client",
    version: "1.0.0",
    protocolVersion: "2024-11-05",
    serverCommand: PHP_BINARY . " bin/console masdr3a:operative:run" // Adjust to your specific server runner if needed
)]
class QuickBooksMcpClient extends AbstractMcpClient
{
    public function getValidationRules(): ValidationInterface
    {
        return new Validation(
            (new SyntaxRulesCollection())
                // Enforce strict typing for the createInvoice payload
                ->add(SyntaxRule::expect('createInvoice', 'txn_id')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'vendor_id')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'amount')->toBeNumber())
                ->add(SyntaxRule::expect('createInvoice', 'date')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'shipToAddressStreet')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'shipToAddressCity')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'shipToAddressState')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'shipToAddressPostalCode')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'shipToAddressCountry')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'billToAddressStreet')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'billToAddressCity')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'billToAddressState')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'billToAddressPostalCode')->toBeString())
                ->add(SyntaxRule::expect('createInvoice', 'billToAddressCountry')->toBeString())
                ->add(SyntaxRule::expect('deleteInvoice', 'txn_id')->toBeString())
                ->add(SyntaxRule::expect('createCustomer', 'list_id')->toBeString())
                ->add(SyntaxRule::expect('createCustomer', 'name')->toBeString())
                ->add(SyntaxRule::expect('createCustomer', 'company_name')->toBeString())
                ->add(SyntaxRule::expect('createCustomer', 'email')->toBeString())
                ->add(SyntaxRule::expect('deleteCustomer', 'list_id')->toBeString())
                ->add(SyntaxRule::expect('createItem', 'list_id')->toBeString())
                ->add(SyntaxRule::expect('createItem', 'name')->toBeString())
                ->add(SyntaxRule::expect('createItem', 'sales_price')->toBeNumber())
                ->add(SyntaxRule::expect('createItem', 'type')->toBeString())
                ->add(SyntaxRule::expect('deleteItem', 'list_id')->toBeString())
            ,

            (new SemanticRulesCollection())
                ->add(SemanticRule::forArgument('createInvoice', 'amount')->between(0.01, 9999.99))
                ->add(SemanticRule::forArgument('createItem', 'sales_price')->between(0.01, 9999.99))
        );
    }
}
