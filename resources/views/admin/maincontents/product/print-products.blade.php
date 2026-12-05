<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Shelf Tickets</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 0;
        }

        body {
            margin: 0;
            font-family: Helvetica, sans-serif;
        }

        .label-sheet {
            position: relative;
            height: 287mm;
        }

        .label-sheet + .label-sheet {
            page-break-before: always;
        }

        .label {
            position: absolute;
            width: 108pt;
            height: 60pt;
            text-align: center;
        }

        .label-content {
            margin: 0.7mm;
            border: 0.35pt solid #777;
            height: 19.3mm;
            overflow: hidden;
        }

        .price {
            margin: 1mm 1mm 0;
            font-size: 25pt;
            font-weight: bold;
            line-height: 28pt;
            white-space: nowrap;
        }

        .name {
            margin: 0 1mm;
            font-size: 9pt;
            line-height: 10pt;
            overflow-wrap: break-word;
        }
    </style>
</head>
<body>
    @php
        // The Avery L7651 Word template measures positions in twips (20 per point).
        $columns = 5;
        $rows = 13;
        $left = 274;
        $top = 617;
        $columnPitch = 2303;
        $rowPitch = 1200;
    @endphp
    @foreach(array_chunk($products, $columns * $rows) as $sheet)
        <div class="label-sheet">
            @foreach($sheet as $index => $product)
                @php
                    $x = ($left + ($index % $columns) * $columnPitch) / 20;
                    $y = ($top + intdiv($index, $columns) * $rowPitch) / 20;
                @endphp
                <div class="label" style="left: {{ $x }}pt; top: {{ $y }}pt;">
                    <div class="label-content">
                        <div class="price">{{ $product['price'] }}</div>
                        <div class="name">{{ $product['name'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</body>
</html>
