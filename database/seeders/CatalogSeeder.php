<?php

namespace Database\Seeders;

use App\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('services')) {
            throw new RuntimeException('Aplica primero la migración de services en la base autorizada.');
        }

        DB::transaction(function (): void {
            foreach ($this->entries() as $entry) {
                $code = $entry['code'];
                if (Service::where('code', $code)->exists()) {
                    continue; // An administrator may already have edited this publication.
                }
                $nameKey = Service::nameKey($entry['name']);
                if (Service::where('name_key', $nameKey)->exists()) {
                    throw new RuntimeException("El nombre inicial '{$entry['name']}' ya pertenece a otra publicación.");
                }
                $service = new Service(collect($entry)->except('code')->all());
                $service->code = $code;
                $service->name_key = $nameKey;
                $service->save();
            }
        });
    }

    private function entries(): array
    {
        $individual = static fn (string $code, string $name, string $description, string $price, string $unit = 'service', string $mode = Service::PROFESSIONAL): array => [
            'code' => $code, 'name' => $name, 'description' => $description,
            'publication_type' => Service::INDIVIDUAL, 'attention_mode' => $mode,
            'price_type' => Service::FIXED, 'base_price' => $price, 'price_unit' => $unit,
            'tax_display' => 'plus_iva', 'price_provisional' => true,
            'included_services' => null, 'duration_days' => null, 'is_active' => true,
        ];

        $entries = [
            $individual(Service::TAX_CALCULATOR, 'Calculadora fiscal preliminar para docentes',
                'Herramienta dirigida a docentes de secundaria que permite obtener una estimación preliminar de su situación fiscal anual mediante la captura manual de ingresos, retenciones y deducciones personales. Incluye descarga del resultado en PDF y una validación profesional opcional por parte del contador.', '500.00', 'service', Service::AUTOMATED),
            $individual('annual_return', 'Declaración anual de personas físicas',
                'Servicio independiente de la calculadora fiscal: revisión, preparación y presentación de la declaración anual de personas físicas por un contador profesional, considerando ingresos, retenciones y deducciones aplicables. El precio base corresponde a casos sencillos; los casos de mayor complejidad podrán requerir una cotización adicional acordada previamente. La validación opcional de la calculadora no equivale a este servicio.', '900.00'),
            $individual('fiscal_advice', 'Asesoría fiscal y contable',
                'Orientación personalizada en materia fiscal y contable para resolver dudas, conocer las obligaciones del contribuyente y recibir recomendaciones relacionadas con su situación fiscal.', '350.00'),
            $individual('periodic_taxes', 'Cálculo y presentación de impuestos periódicos',
                'Determinación de impuestos y preparación de declaraciones periódicas conforme a las obligaciones fiscales del contribuyente. No incluye la declaración anual, que constituye un servicio independiente.', '600.00'),
            $individual('sat_procedures', 'Trámites ante el SAT y AAFY',
                'Orientación y gestión de trámites fiscales sencillos ante las autoridades correspondientes, de acuerdo con las necesidades del contribuyente.', '300.00'),
            $individual('electronic_invoicing', 'Facturación electrónica',
                'Apoyo en la emisión de comprobantes fiscales digitales conforme a la información proporcionada por el cliente.', '150.00', 'cfdi'),
            $individual('basic_payroll', 'Cálculo de nómina básica',
                'Cálculo básico de percepciones, deducciones y demás conceptos correspondientes a un periodo de nómina, sujeto al alcance acordado con el contador.', '450.00'),
            $individual('basic_accounting', 'Contabilidad general básica',
                'Organización y registro de operaciones contables correspondientes a un periodo mensual, conforme al volumen de operaciones acordado.', '900.00'),
            $individual('financial_analysis', 'Análisis y retroalimentación financiera',
                'Revisión de información financiera para identificar la situación económica del cliente y proporcionar recomendaciones que apoyen la toma de decisiones.', '600.00'),
        ];

        $basic = [
            ['code' => 'fiscal_advice', 'label' => 'Asesoría fiscal y contable', 'cadence' => null],
            ['code' => 'periodic_taxes', 'label' => 'Cálculo y presentación de impuestos', 'cadence' => null],
            ['code' => 'sat_procedures', 'label' => 'Trámites ante el SAT y AAFY', 'cadence' => null],
            ['code' => 'electronic_invoicing', 'label' => 'Facturación electrónica', 'cadence' => null],
            ['code' => 'financial_analysis', 'label' => 'Retroalimentación mediante análisis financiero', 'cadence' => 'Bimestral'],
        ];
        $intermediate = [
            ...array_slice($basic, 0, 4),
            ['code' => 'basic_payroll', 'label' => 'Cálculo de nómina', 'cadence' => null],
            ['code' => 'basic_accounting', 'label' => 'Contabilidad general', 'cadence' => null],
            $basic[4],
        ];
        $entries[] = [
            'code' => 'basic_package', 'name' => 'Paquete Básico',
            'description' => 'Diseñado para personas físicas que no necesitan llevar contabilidad general y requieren principalmente atención fiscal. Los servicios incluidos se atienden externamente mediante WhatsApp.',
            'publication_type' => Service::PACKAGE, 'attention_mode' => Service::PROFESSIONAL,
            'price_type' => Service::FIXED, 'base_price' => '1000.00', 'price_unit' => 'month',
            'tax_display' => 'plus_iva', 'price_provisional' => false,
            'included_services' => $basic, 'duration_days' => 30, 'is_active' => true,
        ];
        $entries[] = [
            'code' => 'intermediate_package', 'name' => 'Paquete Intermedio',
            'description' => 'Diseñado para personas físicas o morales que requieren llevar registros contables, pero no necesitan un control estricto mediante conciliación de estados de cuenta. La cotización y contratación se realizarán externamente.',
            'publication_type' => Service::PACKAGE, 'attention_mode' => Service::PROFESSIONAL,
            'price_type' => Service::QUOTE, 'base_price' => null, 'price_unit' => null,
            'tax_display' => 'pending', 'price_provisional' => false,
            'included_services' => $intermediate, 'duration_days' => null, 'is_active' => true,
        ];

        return $entries;
    }
}
