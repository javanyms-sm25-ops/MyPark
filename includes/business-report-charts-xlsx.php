<?php

require_once __DIR__ . '/attendance-export-xlsx.php';

class MyParkFinancialWorkbook extends \Shuchkin\SimpleXLSXGen {
    public function addActivityCharts(array $buckets, bool $year): void {
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $pack = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $this->template['xl/worksheets/_rels/sheet2.xml.rels'] =
            '<Relationships xmlns="' . $pack . '"><Relationship Id="rId1" Type="' . $office . '/drawing" Target="../drawings/drawing1.xml"/></Relationships>';
        $anchors = $relations = $types = '';
        foreach ($year ? ['bar', 'pie'] : ['bar'] as $i => $kind) {
            $id = $i + 1;
            $row = $i === 0 ? 1 : 22;
            $end = $row + 19;
            $anchors .= '<xdr:twoCellAnchor><xdr:from><xdr:col>6</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $row . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:from>'
                . '<xdr:to><xdr:col>17</xdr:col><xdr:colOff>0</xdr:colOff><xdr:row>' . $end . '</xdr:row><xdr:rowOff>0</xdr:rowOff></xdr:to>'
                . '<xdr:graphicFrame macro=""><xdr:nvGraphicFramePr><xdr:cNvPr id="' . $id . '" name="Financial chart ' . $id . '"/><xdr:cNvGraphicFramePr/></xdr:nvGraphicFramePr>'
                . '<xdr:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/></xdr:xfrm><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
                . '<c:chart r:id="rId' . $id . '"/></a:graphicData></a:graphic></xdr:graphicFrame><xdr:clientData/></xdr:twoCellAnchor>';
            $relations .= '<Relationship Id="rId' . $id . '" Type="' . $office . '/chart" Target="../charts/chart' . $id . '.xml"/>';
            $types .= '<Override PartName="/xl/charts/chart' . $id . '.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
            $this->template['xl/charts/chart' . $id . '.xml'] = $this->chart($kind, $buckets);
        }
        $this->template['xl/drawings/drawing1.xml'] = '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing"'
            . ' xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:r="' . $office . '">'
            . $anchors . '</xdr:wsDr>';
        $this->template['xl/drawings/_rels/drawing1.xml.rels'] = '<Relationships xmlns="' . $pack . '">' . $relations . '</Relationships>';
        $this->template['[Content_Types].xml'] = str_replace('</Types>',
            '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>'
            . $types . '</Types>', $this->template['[Content_Types].xml']);
    }

    protected function _writeEntry($fh, &$directory, $filename, $data) {
        if ($filename === 'xl/worksheets/sheet2.xml' && isset($this->template['xl/drawings/drawing1.xml'])) {
            $data = str_replace('</worksheet>', '<drawing r:id="rId1"/></worksheet>', $data);
        }
        return parent::_writeEntry($fh, $directory, $filename, $data);
    }

    private function chart(string $kind, array $buckets): string {
        $last = count($buckets) + 1;
        $categoryPoints = '';
        foreach ($buckets as $index => $bucket) {
            $categoryPoints .= '<c:pt idx="' . $index . '"><c:v>' . attendance_xlsx_xml($bucket['detail']) . '</c:v></c:pt>';
        }
        $categories = '<c:strCache><c:ptCount val="' . count($buckets) . '"/>' . $categoryPoints . '</c:strCache>';
        $series = static function (int $index, string $col, string $label, string $color) use ($last, $kind, $buckets, $categories): string {
            $points = '';
            foreach ($buckets as $position => $bucket) {
                $amount = $bucket[$index === 0 ? 'payments' : 'refunds'];
                $points .= '<c:pt idx="' . $position . '"><c:v>' . number_format($amount / 100, 2, '.', '') . '</c:v></c:pt>';
            }
            $numbers = '<c:numCache><c:formatCode>0.00</c:formatCode><c:ptCount val="' . count($buckets) . '"/>' . $points . '</c:numCache>';
            $fill = $kind === 'bar' ? '<c:spPr><a:solidFill><a:srgbClr val="' . $color . '"/></a:solidFill></c:spPr>' : '';
            return '<c:ser><c:idx val="' . $index . '"/><c:order val="' . $index . '"/><c:tx><c:v>' . attendance_xlsx_xml(t($label)) . '</c:v></c:tx>' . $fill
                . '<c:cat><c:strRef><c:f>Activity!$A$2:$A$' . $last . '</c:f>' . $categories . '</c:strRef></c:cat>'
                . '<c:val><c:numRef><c:f>Activity!$' . $col . '$2:$' . $col . '$' . $last . '</c:f>' . $numbers . '</c:numRef></c:val></c:ser>';
        };
        $payments = $series(0, 'B', 'Parking payments', '194578');
        if ($kind === 'pie') {
            $plot = '<c:pieChart><c:varyColors val="1"/>' . $payments . '</c:pieChart>';
        } else {
            $plot = '<c:barChart><c:barDir val="col"/><c:grouping val="clustered"/>' . $payments . $series(1, 'C', 'Refunds to wallet', '167D84')
                . '<c:axId val="110"/><c:axId val="120"/></c:barChart>'
                . '<c:catAx><c:axId val="110"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:axPos val="b"/><c:crossAx val="120"/><c:crosses val="autoZero"/></c:catAx>'
                . '<c:valAx><c:axId val="120"/><c:scaling><c:orientation val="minMax"/></c:scaling><c:axPos val="l"/><c:majorGridlines/><c:numFmt formatCode="[$RM]#,##0.00" sourceLinked="0"/>'
                . '<c:crossAx val="110"/><c:crosses val="autoZero"/></c:valAx>';
        }
        $title = attendance_xlsx_xml(t($kind === 'pie' ? 'Share of annual parking payments' : 'Parking activity chart'));
        return '<c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><c:chart>'
            . '<c:title><c:tx><c:rich><a:bodyPr/><a:lstStyle/><a:p><a:r><a:t>' . $title . '</a:t></a:r></a:p></c:rich></c:tx></c:title>'
            . '<c:plotArea><c:layout/>' . $plot . '</c:plotArea><c:legend><c:legendPos val="b"/></c:legend><c:plotVisOnly val="1"/></c:chart></c:chartSpace>';
    }
}
