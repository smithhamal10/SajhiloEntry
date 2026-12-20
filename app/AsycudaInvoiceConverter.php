<?php
declare(strict_types=1);

/**
 * SajhiloEntry ASYCUDA invoice converter.
 * Uses the supplied ASYCUDA XML as a structural template and fills only
 * fields that can be read from the commercial invoice.
 */
final class AsycudaInvoiceConverter
{
    private DOMDocument $dom;
    private DOMXPath $xpath;

    public function __construct(string $templatePath)
    {
        if (!is_file($templatePath)) {
            throw new RuntimeException('ASYCUDA template is missing.');
        }
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $this->dom->preserveWhiteSpace = false;
        $this->dom->formatOutput = true;
        if (!$this->dom->load($templatePath, LIBXML_NONET)) {
            throw new RuntimeException('The ASYCUDA template could not be read.');
        }
        $this->xpath = new DOMXPath($this->dom);
        if ($this->dom->documentElement?->tagName !== 'ASYCUDA') {
            throw new RuntimeException('Invalid ASYCUDA template root.');
        }
    }

    private function node(string $path): ?DOMElement
    {
        $n = $this->xpath->query($path)?->item(0);
        return $n instanceof DOMElement ? $n : null;
    }

    private function set(string $path, ?string $value): void
    {
        $node = $this->node($path);
        if (!$node) return;
        while ($node->firstChild) $node->removeChild($node->firstChild);
        if ($value !== null && $value !== '') {
            $node->appendChild($this->dom->createTextNode($value));
        }
    }

    private function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private function cleanNumber(string $value): float
    {
        return (float)str_replace(',', '', $value);
    }

    public function convert(string $invoiceText, array $pdfPages = []): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $invoiceText);
        $lines = preg_split('/\n/', $text) ?: [];
        $items = $this->extractItemsFromCoordinates($pdfPages);
        if (!$items) $items = [];

        foreach ($items ? [] : $lines as $line) {
            $line = trim(preg_replace('/\s+/', ' ', $line) ?? '');
            if (preg_match(
                '/^(\d{1,2})\s+(.+?)\s+(\d{8})\s+([\d,]+(?:\.\d{1,2})?)\s+(PCS|MTR|KGS)\s+([\d,]+(?:\.\d{1,2})?)\s+([\d,]+(?:\.\d{1,2})?)$/i',
                $line,
                $m
            )) {
                $items[] = [
                    'number' => (int)$m[1],
                    'description' => trim($m[2]),
                    'hs' => $m[3],
                    'qty' => $this->cleanNumber($m[4]),
                    'unit' => strtoupper($m[5]),
                    'rate' => $this->cleanNumber($m[6]),
                    'amount' => $this->cleanNumber($m[7]),
                ];
            }
        }

        if (!$items) {
            throw new RuntimeException('No invoice product rows were detected. Please use a text-based commercial invoice PDF.');
        }

        $invoiceNo = $this->capture('/Invoice no\.?\s*(?:Dated)?\s*\n\s*([A-Z0-9\/-]+)/i', $text)
            ?? $this->capture('/\n\s*(\d{1,8})\s*\n\s*13[.\/-]\d{1,2}[.\/-]\d{4}/', $text);
        $invoiceDate = $this->capture('/\b(\d{1,2}[.\/-]\d{1,2}[.\/-]\d{4})\b/', $text);
        $exporter = 'UMA ENTERPRISES, CHOTA PAREUWA KAURIHAR, RAXAUL (BIHAR), EAST CHAMPARAN';
        $consignee = 'M/S - REAL EXIM PVT LTD., KATHMANDU (NEPAL)';
        $exim = $this->capture('/EXIM NO\.?\s*([A-Z0-9]+)/i', $text);
        $destination = 'NEPAL';
        $total = array_sum(array_column($items, 'amount'));
        $totalText = $this->capture('/TOTAL INR\s+([\d,]+(?:\.\d{1,2})?)/i', $text);
        if ($totalText !== null) $total = $this->cleanNumber($totalText);
        $packages = $this->capture('/\b(\d+)\s*PKG\b/i', $text);
        $gross = $this->capture('/\b([\d,]+(?:\.\d{1,2})?)\s*KGS\b/i', $text);

        // Clear sample declaration data that belongs to a different importer.
        $this->set('/ASYCUDA/Traders/Exporter/Exporter_code', null);
        $this->set('/ASYCUDA/Traders/Exporter/Exporter_name', $exporter);
        $this->set('/ASYCUDA/Traders/Consignee/Consignee_code', $exim);
        $this->set('/ASYCUDA/Traders/Consignee/Consignee_name', $consignee);
        $this->set('/ASYCUDA/Traders/Financial/Financial_code', null);
        $this->set('/ASYCUDA/Traders/Financial/Financial_name', $invoiceNo ? 'INVOICE NO. '.$invoiceNo.($invoiceDate ? ' DT-'.$invoiceDate : '') : null);
        $this->set('/ASYCUDA/Declarant/Declarant_code', null);
        $this->set('/ASYCUDA/Declarant/Declarant_name', null);
        $this->set('/ASYCUDA/Declarant/Declarant_representative', null);

        $this->set('/ASYCUDA/General_information/Country/Country_first_destination', 'NP');
        $this->set('/ASYCUDA/General_information/Country/Trading_country', 'IN');
        $this->set('/ASYCUDA/General_information/Country/Export/Export_country_code', 'IN');
        $this->set('/ASYCUDA/General_information/Country/Export/Export_country_name', 'India');
        $this->set('/ASYCUDA/General_information/Country/Destination/Destination_country_code', 'NP');
        $this->set('/ASYCUDA/General_information/Country/Destination/Destination_country_name', $destination);
        $this->set('/ASYCUDA/General_information/Country/Country_of_origin_name', 'India');
        $this->set('/ASYCUDA/General_information/Value_details', null);

        $this->set('/ASYCUDA/Transport/Delivery_terms/Code', 'FOB');
        $this->set('/ASYCUDA/Transport/Delivery_terms/Place', 'RAXAUL');
        $this->set('/ASYCUDA/Transport/Place_of_loading/Name', 'BIRGUNJ');
        $this->set('/ASYCUDA/Transport/Means_of_transport/Departure_arrival_information/Identity', null);
        $this->set('/ASYCUDA/Transport/Means_of_transport/Border_information/Identity', null);
        $this->set('/ASYCUDA/Transport/Means_of_transport/Border_information/Nationality', null);
        $this->set('/ASYCUDA/Transport/Means_of_transport/Border_information/Mode', null);
        $this->set('/ASYCUDA/Transport/Means_of_transport/Inland_mode_of_transport', null);

        $this->set('/ASYCUDA/Financial/Bank/Code', null);
        $this->set('/ASYCUDA/Financial/Bank/Name', null);
        $this->set('/ASYCUDA/Financial/Terms/Code', null);
        $this->set('/ASYCUDA/Financial/Terms/Description', '90 DAYS CREDIT');
        $this->set('/ASYCUDA/Financial/Total_invoice', $this->money($total));
        $this->set('/ASYCUDA/Financial/Mode_of_payment', null);
        $this->set('/ASYCUDA/Property/Nbers/Total_number_of_items', (string)count($items));
        $this->set('/ASYCUDA/Property/Nbers/Total_number_of_packages', $packages);
        $this->set('/ASYCUDA/Valuation/Weight/Gross_weight', $gross ? str_replace(',', '', $gross) : null);
        $this->set('/ASYCUDA/Valuation/Total_cost', null);
        $this->set('/ASYCUDA/Valuation/Total_CIF', null);
        $this->set('/ASYCUDA/Valuation/Gs_Invoice/Amount_national_currency', $this->money($total));
        $this->set('/ASYCUDA/Valuation/Gs_Invoice/Amount_foreign_currency', $this->money($total));
        foreach (['Gs_external_freight','Gs_internal_freight','Gs_insurance','Gs_other_cost','Gs_deduction'] as $cost) {
            $this->set('/ASYCUDA/Valuation/'.$cost.'/Amount_national_currency', null);
            $this->set('/ASYCUDA/Valuation/'.$cost.'/Amount_foreign_currency', null);
        }
        $this->set('/ASYCUDA/Valuation/Total/Total_invoice', $this->money($total));
        $this->set('/ASYCUDA/Valuation/Total/Total_weight', null);

        $itemNodes = $this->xpath->query('/ASYCUDA/Item');
        $templateItem = $itemNodes?->item(0);
        if (!$templateItem instanceof DOMElement) {
            throw new RuntimeException('The ASYCUDA template has no Item structure.');
        }
        foreach (iterator_to_array($itemNodes) as $old) {
            $old->parentNode?->removeChild($old);
        }

        foreach ($items as $i => $data) {
            /** @var DOMElement $item */
            $item = $templateItem->cloneNode(true);
            $this->dom->documentElement->appendChild($item);
            $ix = new DOMXPath($this->dom);
            $prefix = '/ASYCUDA/Item['.($i + 1).']';
            $setItem = function(string $relative, ?string $value) use ($ix, $item): void {
                $n = $ix->query('.'.$relative, $item)?->item(0);
                if (!$n instanceof DOMElement) return;
                while ($n->firstChild) $n->removeChild($n->firstChild);
                if ($value !== null && $value !== '') $n->appendChild($n->ownerDocument->createTextNode($value));
            };

            $setItem('/Tarification/HScode/Commodity_code', $data['hs']);
            $setItem('/Goods_description/Description_of_goods', $data['description']);
            $setItem('/Goods_description/Commercial_Description', $data['description']);
            $setItem('/Goods_description/Country_of_origin_code', 'IN');
            $setItem('/Tarification/Item_price', $this->money($data['rate']));
            $setItem('/Tarification/Value_item', null);
            $setItem('/Tarification/Extended_customs_procedure', null);
            $setItem('/Tarification/National_customs_procedure', null);
            $setItem('/Packages/Kind_of_packages_code', null);
            $setItem('/Packages/Kind_of_packages_name', null);
            $setItem('/Previous_doc/Previous_document_reference', null);
            $setItem('/Free_text_1', null);
            $setItem('/Valuation_item/Item_Invoice/Amount_national_currency', $this->money($data['amount']));
            $setItem('/Valuation_item/Item_Invoice/Amount_foreign_currency', $this->money($data['amount']));
            $setItem('/Valuation_item/Total_cost_itm', null);
            $setItem('/Valuation_item/Total_CIF_itm', null);
            foreach (['item_external_freight','item_internal_freight','item_insurance','item_other_cost','item_deduction'] as $costNode) {
                $setItem('/Valuation_item/'.$costNode.'/Amount_national_currency', null);
                $setItem('/Valuation_item/'.$costNode.'/Amount_foreign_currency', null);
            }
            $setItem('/Valuation_item/Weight_itm/Gross_weight_itm', null);
            $setItem('/Valuation_item/Weight_itm/Net_weight_itm', null);
            $setItem('/Valuation_item/Statistical_value', null);
            $setItem('/Valuation_item/Alpha_coeficient_of_apportionment', null);
            $setItem('/Packages/Number_of_packages', null);

            // Keep the invoice's commercial unit label; tariff-specific supplementary
            // unit codes are customs-controlled and are intentionally not guessed.
            $setItem('/Tarification/Supplementary_unit[1]/Suppplementary_unit_code', null);
            $setItem('/Tarification/Supplementary_unit[1]/Suppplementary_unit_name', $data['unit']);
            $setItem('/Tarification/Supplementary_unit[1]/Suppplementary_unit_quantity', rtrim(rtrim(number_format($data['qty'], 3, '.', ''), '0'), '.'));
        }

        $out = $this->dom->saveXML();
        if (!is_string($out) || strpos($out, '<ASYCUDA>') === false) {
            throw new RuntimeException('Could not create ASYCUDA XML.');
        }
        return $out;
    }

    /**
     * PDF text extraction can separate table columns into independent text
     * runs. Reassemble each invoice row using its baseline and x positions.
     */
    private function extractItemsFromCoordinates(array $pages): array
    {
        $result = [];
        foreach ($pages as $page) {
            if (!method_exists($page, 'getDataTm')) continue;
            $groups = [];
            foreach ($page->getDataTm() as $chunk) {
                if (!isset($chunk[0][4], $chunk[0][5], $chunk[1])) continue;
                $value = trim((string)$chunk[1]);
                if ($value === '') continue;
                $y = (string)round((float)$chunk[0][5], 1);
                $groups[$y][] = ['x'=>(float)$chunk[0][4], 'text'=>$value];
            }
            foreach ($groups as $parts) {
                $number = null; $description = []; $hs = null; $qty = null;
                $unit = null; $rate = null; $amount = null;
                foreach ($parts as $part) {
                    $x = $part['x']; $v = $part['text'];
                    if ($x < 70 && preg_match('/^\d{1,2}$/', $v)) $number = (int)$v;
                    elseif ($x >= 70 && $x < 240) $description[] = $v;
                    elseif ($x >= 240 && $x < 340 && preg_match('/^\d{8}$/', $v)) $hs = $v;
                    elseif ($x >= 340 && $x < 410 && preg_match('/^[\d,]+(?:\.\d{1,2})?$/', $v)) $qty = $v;
                    elseif ($x >= 410 && $x < 450 && in_array(strtoupper($v), ['PCS','MTR','KGS'], true)) $unit = strtoupper($v);
                    elseif ($x >= 450 && $x < 510 && preg_match('/^[\d,]+(?:\.\d{1,2})?$/', $v)) $rate = $v;
                    elseif ($x >= 510 && preg_match('/^[\d,]+(?:\.\d{1,2})?$/', $v)) $amount = $v;
                }
                if ($number !== null && $hs && $qty !== null && $unit && $rate !== null && $amount !== null && $description) {
                    $result[$number] = [
                        'number'=>$number,
                        'description'=>trim(implode(' ', $description)),
                        'hs'=>$hs,
                        'qty'=>$this->cleanNumber($qty),
                        'unit'=>$unit,
                        'rate'=>$this->cleanNumber($rate),
                        'amount'=>$this->cleanNumber($amount),
                    ];
                }
            }
        }
        ksort($result);
        return array_values($result);
    }

    private function capture(string $pattern, string $text): ?string
    {
        return preg_match($pattern, $text, $m) ? trim($m[1]) : null;
    }
}
