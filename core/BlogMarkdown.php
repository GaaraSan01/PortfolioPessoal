<?php

/** Renderiza o Markdown do blog, com blocos :::tabs, para o site e para a prévia do painel. */
class BlogMarkdown extends Parsedown
{
    private ?array $references = null;

    public function __construct()
    {
        $this->setSafeMode(true);
    }

    protected function textElements($text)
    {
        $elements = parent::textElements($text);
        if ($this->references !== null) {
            $this->DefinitionData['Reference'] = ($this->DefinitionData['Reference'] ?? []) + $this->references;
        }
        return $elements;
    }

    public static function render(string $markdown): string
    {
        $parser = new self();
        if (!str_contains($markdown, ':::tabs')) {
            return $parser->text($markdown);
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $markdown));
        $count = count($lines);

        // Marca as linhas que estão fora de blocos de código cercados.
        $outside = array_fill(0, $count, true);
        $fence = null;
        for ($i = 0; $i < $count; $i++) {
            $indent = strspn($lines[$i], ' ');
            $text = substr($lines[$i], $indent);
            if ($fence !== null) {
                $outside[$i] = false;
                $len = strspn($text, $fence[0]);
                if ($len >= $fence[1] && chop(substr($text, $len), ' ') === '') {
                    $fence = null;
                }
            } elseif ($indent < 4 && preg_match('/^(`{3,}|~{3,})(.*)$/D', $text, $m)) {
                if (!str_contains($m[2], '`')) {
                    $fence = [$m[1][0], strlen($m[1])];
                    $outside[$i] = false;
                }
            }
        }

        $segments = [];
        $plain = [];
        $found = false;

        for ($i = 0; $i < $count; $i++) {
            if (!$outside[$i] || !preg_match('/^:::tabs(?:[ \t]+(.*?))?[ \t]*$/D', $lines[$i], $open)) {
                $plain[] = $lines[$i];
                continue;
            }

            $title = trim($open[1] ?? '');
            $intro = [];
            $tabs = [];
            $end = null;

            for ($j = $i + 1; $j < $count; $j++) {
                $line = $lines[$j];
                if ($outside[$j]) {
                    if (preg_match('/^:::[ \t]*$/D', $line)) {
                        $end = $j;
                        break;
                    }
                    if (preg_match('/^:::tabs(?:[ \t].*)?$/D', $line)) {
                        break;
                    }
                    if (preg_match('/^:::tab(?:[ \t]+(.*?))?[ \t]*$/D', $line, $tab)) {
                        $name = trim($tab[1] ?? '');
                        if ($name === '') {
                            break;
                        }
                        $tabs[] = ['name' => $name, 'lines' => []];
                        continue;
                    }
                }
                if ($tabs) {
                    $tabs[count($tabs) - 1]['lines'][] = $line;
                } else {
                    $intro[] = $line;
                }
            }

            // Sintaxe incompleta: mantém o texto como Markdown comum.
            if ($end === null || !$tabs) {
                $plain[] = $lines[$i];
                continue;
            }

            $segments[] = ['plain' => implode("\n", $plain)];
            $plain = [];
            $segments[] = ['title' => $title, 'intro' => implode("\n", $intro), 'tabs' => $tabs];
            $found = true;
            $i = $end;
        }

        if (!$found) {
            return $parser->text($markdown);
        }
        $segments[] = ['plain' => implode("\n", $plain)];

        // Links por referência continuam valendo em todo o post.
        $parser->text($markdown);
        $parser->references = $parser->DefinitionData['Reference'] ?? [];

        $e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '';
        $group = 0;

        foreach ($segments as $segment) {
            if (isset($segment['plain'])) {
                if (trim($segment['plain']) !== '') {
                    $html .= $parser->text($segment['plain']) . "\n";
                }
                continue;
            }

            $group++;
            $id = "md-tabs-$group";
            $html .= '<section class="md-tabs" data-md-tabs>';
            $intro = trim($segment['intro']) !== '' ? $parser->text($segment['intro']) : '';
            if ($segment['title'] !== '' || $intro !== '') {
                $html .= '<div class="md-tabs-header">';
                if ($segment['title'] !== '') {
                    $html .= '<p class="md-tabs-title" id="' . $id . '-title">' . $e($segment['title']) . '</p>';
                }
                if ($intro !== '') {
                    $html .= '<div class="md-tabs-intro">' . $intro . '</div>';
                }
                $html .= '</div>';
            }

            $label = $segment['title'] !== ''
                ? ' aria-labelledby="' . $id . '-title"'
                : ' aria-label="Etapas"';
            $html .= '<div class="md-tabs-grid"><div class="md-tabs-list" role="tablist" aria-orientation="vertical"' . $label . ' hidden>';

            foreach ($segment['tabs'] as $n => $tab) {
                $number = $n + 1;
                $selected = $n === 0 ? 'true' : 'false';
                $tabindex = $n === 0 ? '0' : '-1';
                $html .= '<button type="button" class="md-tabs-tab" role="tab" id="' . $id . '-tab-' . $number . '"'
                    . ' aria-controls="' . $id . '-panel-' . $number . '" aria-selected="' . $selected . '" tabindex="' . $tabindex . '">'
                    . $number . '. ' . $e($tab['name']) . '</button>';
            }
            $html .= '</div><div class="md-tabs-panels">';

            foreach ($segment['tabs'] as $n => $tab) {
                $number = $n + 1;
                $html .= '<div class="md-tabs-panel" id="' . $id . '-panel-' . $number . '">'
                    . '<p class="md-tabs-label">Etapa ' . str_pad((string)$number, 2, '0', STR_PAD_LEFT) . ' · ' . $e($tab['name']) . '</p>'
                    . $parser->text(implode("\n", $tab['lines']))
                    . '</div>';
            }
            $html .= '</div></div></section>' . "\n";
        }

        return trim($html, "\n");
    }
}
