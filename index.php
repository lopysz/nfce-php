<?php
require __DIR__.'/vendor/autoload.php';
use NFePHP\Common\Certificate;
use NFePHP\NFe\{Make, Tools, Complements};
use NFePHP\NFe\Common\Standardize;

ini_set('display_errors', '0'); // avisos do PHP não podem sujar o JSON
header('Content-Type: application/json');
function sair($c, $d) { http_response_code($c); echo json_encode($d); exit; }
function env($n) { $v = getenv($n); if ($v === false || $v === '') sair(500, ['erro' => "Falta configurar $n"]); return $v; }
if (!hash_equals(env('NFCE_CHAVE'), $_SERVER['HTTP_X_CHAVE'] ?? '')) sair(401, ['erro' => 'Não autorizado']);
$in = json_decode(file_get_contents('php://input'), true);
$fiscal = json_decode(file_get_contents(__DIR__.'/fiscal.json'), true);
$o = fn($a) => (object) $a;

try {
  $config = json_encode(['atualizacao' => date('Y-m-d H:i:s'), 'tpAmb' => 2, // só homologação
    'razaosocial' => env('EMIT_RAZAO'), 'siglaUF' => 'SP', 'cnpj' => env('EMIT_CNPJ'),
    'schemes' => 'PL_009_V4', 'versao' => '4.00', 'CSC' => env('CSC'), 'CSCid' => env('CSC_ID')]);
  $tools = new Tools($config, Certificate::readPfx(base64_decode(env('CERT_PFX_BASE64')), env('CERT_SENHA')));
  $tools->model('65');

  $nfe = new Make();
  $nfe->taginfNFe($o(['versao' => '4.00']));
  $nfe->tagide($o(['cUF' => 35, 'natOp' => 'VENDA', 'mod' => 65, 'serie' => 1, 'nNF' => (int) $in['numero'],
    'dhEmi' => (new DateTime('now', new DateTimeZone('America/Sao_Paulo')))->format('c'), 'tpNF' => 1,
    'idDest' => 1, 'cMunFG' => 3552502, 'tpImp' => 4, 'tpEmis' => 1, 'tpAmb' => 2, 'finNFe' => 1,
    'indFinal' => 1, 'indPres' => 1, 'procEmi' => 0, 'verProc' => '1.0']));
  $nfe->tagemit($o(['CNPJ' => env('EMIT_CNPJ'), 'xNome' => env('EMIT_RAZAO'), 'IE' => env('EMIT_IE'), 'CRT' => 1]));
  $nfe->tagenderEmit($o(['xLgr' => env('EMIT_RUA'), 'nro' => env('EMIT_NUMERO'), 'xBairro' => env('EMIT_BAIRRO'),
    'cMun' => 3552502, 'xMun' => 'Suzano', 'UF' => 'SP', 'CEP' => env('EMIT_CEP'), 'cPais' => 1058, 'xPais' => 'Brasil']));

  $total = 0;
  foreach ($in['itens'] as $k => $i) {
    $n = $k + 1;
    $f = $fiscal['porItem'][$i['nome']] ?? $fiscal['padrao'];
    $v = round($i['preco'] * $i['qtd'], 2);
    $total += $v;
    $nome = $n === 1 ? 'NOTA FISCAL EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL' : $i['nome'];
    $nfe->tagprod($o(['item' => $n, 'cProd' => (string) $n, 'cEAN' => 'SEM GTIN', 'xProd' => $nome,
      'NCM' => $f['ncm'], 'CFOP' => $f['cfop'], 'uCom' => 'UN', 'qCom' => $i['qtd'], 'vUnCom' => $i['preco'],
      'vProd' => number_format($v, 2, '.', ''), 'cEANTrib' => 'SEM GTIN', 'uTrib' => 'UN',
      'qTrib' => $i['qtd'], 'vUnTrib' => $i['preco'], 'indTot' => 1]));
    $nfe->tagimposto($o(['item' => $n]));
    $nfe->tagICMSSN($o(['item' => $n, 'orig' => 0, 'CSOSN' => $f['csosn']]));
    $nfe->tagPIS($o(['item' => $n, 'CST' => '49', 'vBC' => 0, 'pPIS' => 0, 'vPIS' => 0]));
    $nfe->tagCOFINS($o(['item' => $n, 'CST' => '49', 'vBC' => 0, 'pCOFINS' => 0, 'vCOFINS' => 0]));
  }
  $nfe->tagtransp($o(['modFrete' => 9]));
  $nfe->tagpag($o(['vTroco' => 0]));
  $pag = ['tPag' => $in['pagamento'], 'vPag' => number_format($total, 2, '.', '')];
  if (in_array($in['pagamento'], ['03', '04'])) $pag['tpIntegra'] = 2;
  $nfe->tagdetPag($o($pag));

  $assinado = $tools->signNFe($nfe->getXML());
  $resp = $tools->sefazEnviaLote([$assinado], str_pad((string) $in['numero'], 15, '0', STR_PAD_LEFT), 1);
  $st = (new Standardize())->toStd($resp);
  $prot = $st->protNFe->infProt ?? null;
  if (!$prot || $prot->cStat != 100) sair(422, ['erro' => 'Sefaz: '.($prot->xMotivo ?? $st->xMotivo)]);
  sair(200, ['chave' => $prot->chNFe, 'protocolo' => $prot->nProt, 'xml' => Complements::toAuthorize($assinado, $resp)]);
} catch (Throwable $e) {
  sair(500, ['erro' => $e->getMessage()]);
}
