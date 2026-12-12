<?php

namespace App\Relatorios;

use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderName;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Gera a planilha (.xlsx) de um relatório: cabeçalho com empresa e geração,
 * filtros aplicados, resumo e a tabela com formatos numéricos nativos do Excel.
 */
class ExportadorExcel
{
    private const VERDE = '1D4D35';

    private const CREME = 'EFE9D8';

    /** Formatos do Excel por tipo de coluna. */
    private const FORMATOS = [
        'inteiro' => '#,##0',
        'litros' => '#,##0.0##',
        'quilos' => '#,##0.0##',
        'moeda' => '"R$" #,##0.00',
        'preco' => '"R$" #,##0.0000',
        'percentual' => '0.0%',
    ];

    /** Grava a planilha em um arquivo temporário e devolve o caminho. */
    public function gerar(Resultado $resultado): string
    {
        $pasta = PastaTemporaria::caminho();
        // Nome único direto (tempnam deixaria um arquivo vazio órfão a cada exportação).
        $caminho = $pasta.DIRECTORY_SEPARATOR.'relatorio-'.Str::uuid().'.xlsx';
        $quantidade = max(count($resultado->colunas), 2);

        $opcoes = new Options(tempFolder: $pasta);
        foreach ($resultado->colunas as $indice => $coluna) {
            $opcoes->setColumnWidth($coluna->largura, $indice + 1);
        }
        $opcoes->mergeCells(0, 1, $quantidade - 1, 1);

        $escritor = new Writer($opcoes);
        $escritor->openToFile($caminho);
        // O Excel não aceita \\ / ? * : [ ] no nome da aba (ex.: "Novembro/2026") e limita a 31 caracteres.
        $escritor->getCurrentSheet()->setName(mb_substr(trim(preg_replace('/[\\\\\/?*:\[\]]+/', '-', $resultado->titulo)), 0, 31));

        $negrito = new Style(fontBold: true);
        $suave = new Style(fontColor: '5F6F66');

        $escritor->addRow(Row::fromValuesWithStyle([$resultado->titulo], new Style(fontBold: true, fontSize: 16, fontColor: self::VERDE), 26));
        $escritor->addRow(Row::fromValuesWithStyle([$resultado->empresa], $negrito));
        $escritor->addRow(Row::fromValuesWithStyle([
            'Gerado em '.$resultado->geradoEm?->format('d/m/Y H:i').($resultado->geradoPor ? ' por '.$resultado->geradoPor : ''),
        ], $suave));
        $escritor->addRow(Row::fromValues([]));

        $escritor->addRow(Row::fromValuesWithStyle(['Filtros'], new Style(fontBold: true, fontColor: self::VERDE)));
        foreach ($resultado->filtros as $filtro) {
            $escritor->addRow(new Row([Cell::fromValue($filtro['rotulo'], $negrito), Cell::fromValue($filtro['valor'])]));
        }
        $escritor->addRow(Row::fromValues([]));

        if ($resultado->resumo !== []) {
            $escritor->addRow(Row::fromValuesWithStyle(['Resumo'], new Style(fontBold: true, fontColor: self::VERDE)));
            foreach ($resultado->resumo as $item) {
                $escritor->addRow(new Row([
                    Cell::fromValue($item['rotulo'], $negrito),
                    $this->celula($item['valor'], $item['tipo']),
                ]));
            }
            $escritor->addRow(Row::fromValues([]));
        }

        $borda = new Border(new BorderPart(BorderName::BOTTOM, 'D3CDB8'));
        $escritor->addRow(new Row(array_map(
            fn (Coluna $c) => Cell::fromValue($c->titulo, new Style(
                fontBold: true,
                fontColor: 'FFFFFF',
                backgroundColor: self::VERDE,
                cellAlignment: $c->numerica() ? CellAlignment::RIGHT : CellAlignment::LEFT,
            )),
            $resultado->colunas,
        ), 20));

        foreach ($resultado->linhas as $linha) {
            $escritor->addRow(new Row(array_map(
                fn (Coluna $c) => $this->celula($linha[$c->chave] ?? null, $c->tipo, new Style(border: $borda)),
                $resultado->colunas,
            )));
        }

        if ($resultado->totais !== []) {
            $escritor->addRow(new Row(array_map(
                fn (Coluna $c) => $this->celula(
                    $resultado->totais[$c->chave] ?? null,
                    is_string($resultado->totais[$c->chave] ?? null) ? 'texto' : $c->tipo,
                    new Style(fontBold: true, backgroundColor: self::CREME),
                ),
                $resultado->colunas,
            )));
        }

        if ($resultado->linhas === []) {
            $escritor->addRow(Row::fromValuesWithStyle(['Nenhum registro encontrado para os filtros informados.'], $suave));
        }

        if ($resultado->observacao) {
            $escritor->addRow(Row::fromValues([]));
            $escritor->addRow(Row::fromValuesWithStyle([$resultado->observacao], new Style(fontItalic: true, fontColor: '5F6F66')));
        }

        $escritor->close();

        return $caminho;
    }

    private function celula(mixed $valor, string $tipo, ?Style $base = null): Cell
    {
        $estilo = $base ?? new Style;

        if (isset(self::FORMATOS[$tipo]) && is_numeric($valor)) {
            return Cell::fromValue(
                $tipo === 'inteiro' ? (int) $valor : (float) $valor,
                $estilo->withFormat(self::FORMATOS[$tipo])->withCellAlignment(CellAlignment::RIGHT),
            );
        }

        return Cell::fromValue($valor === null ? '' : (string) $valor, $estilo);
    }
}
