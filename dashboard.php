<?php
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__.'/app/AsycudaInvoiceConverter.php';
$u=require_active();
$q=db()->prepare('SELECT * FROM conversions WHERE user_id=? ORDER BY id DESC LIMIT 20');
$q->execute([$u['id']]); $rows=$q->fetchAll(); $msg='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf();
    if(empty($_FILES['pdf']['tmp_name']) || $_FILES['pdf']['error']!==UPLOAD_ERR_OK) $msg='Choose a PDF invoice to convert.';
    else {
        $f=$_FILES['pdf']; $max=(int)$config['limits']['max_pdf_mb']*1024*1024;
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $head=file_get_contents($f['tmp_name'],false,null,0,5);
        if($mime!=='application/pdf'||$head!=='%PDF-'||$f['size']>$max) $msg='Please upload a valid PDF within the configured size limit.';
        else {
            try {
                $parser=new Smalot\PdfParser\Parser();
                $pdf=$parser->parseFile($f['tmp_name']);
                $text='';
                foreach($pdf->getPages() as $page) $text.="\n".$page->getText();
                $converter=new AsycudaInvoiceConverter(__DIR__.'/templates/asycuda-template.xml');
                $xmlContent=$converter->convert($text, $pdf->getPages());
                $xmlName=bin2hex(random_bytes(16)).'.xml';
                $xmlDir=__DIR__.'/uploads/xml'; if(!is_dir($xmlDir)) mkdir($xmlDir,0750,true);
                if(file_put_contents($xmlDir.'/'.$xmlName,$xmlContent,LOCK_EX)===false) throw new RuntimeException('Could not save the XML file.');
                $stored=bin2hex(random_bytes(16)).'.pdf';
                $pdfDir=__DIR__.'/uploads/pdfs'; if(!is_dir($pdfDir)) mkdir($pdfDir,0750,true);
                if(!move_uploaded_file($f['tmp_name'],$pdfDir.'/'.$stored)) { @unlink($xmlDir.'/'.$xmlName); throw new RuntimeException('Could not store the uploaded PDF.'); }
                db()->prepare('INSERT INTO conversions(user_id,original_name,stored_name,xml_name) VALUES(?,?,?,?)')->execute([$u['id'],basename($f['name']),$stored,$xmlName]);
                flash('ASYCUDA XML generated. Please review customs-specific fields before submitting it.');
                header('Location: dashboard.php'); exit;
            } catch(Throwable $ex) {
                error_log('SajhiloEntry conversion: '.$ex->getMessage());
                $msg=$ex instanceof RuntimeException ? $ex->getMessage() : 'Could not process this PDF. Please use a readable, text-based commercial invoice.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Workspace | SajhiloEntry</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="app-page">
<nav class="nav"><a class="brand" href="index.php"><span class="brand-mark">S</span>SajhiloEntry</a><div class="nav-right"><span class="smalltext"><?=e($u['name'])?></span><a class="nav-link" href="logout.php">Log out</a></div></nav>
<main class="wrap dashboard-wrap">
  <section class="dash-welcome"><div><div class="eyebrow">YOUR DOCUMENT WORKSPACE</div><h1>Good work starts with a <span>clean entry.</span></h1><p>Convert commercial invoice PDFs into the ASYCUDA declaration XML structure.</p></div><div class="dash-art"><div class="art-orbit"></div><div class="art-doc"><span>ASYCUDA</span><b>XML</b><small>DECLARATION FILE</small></div></div></section>
  <?php show_flash(); if($msg):?><div class="notice error"><?=e($msg)?></div><?php endif?>
  <div class="dashboard-grid">
    <section class="panel upload-panel"><div class="section-kicker">01 / NEW CONVERSION</div><h2>PDF to ASYCUDA XML</h2><p class="muted">Upload your commercial invoice. We’ll extract the invoice details and goods lines into your ASYCUDA template structure.</p>
      <form method="post" enctype="multipart/form-data" id="uploadForm"><input type="hidden" name="csrf" value="<?=csrf()?>">
        <label class="drop-zone" id="dropZone"><input id="pdfInput" type="file" name="pdf" accept="application/pdf,.pdf" required>
          <span class="upload-icon">↑</span><strong>Drop your invoice PDF here</strong><span class="muted">or <u>browse files</u></span><small id="fileName">PDF only · Maximum <?= (int)$config['limits']['max_pdf_mb']?> MB</small>
        </label>
        <div class="upload-foot"><span class="secure-note">⌁ Secure upload · Private workspace</span><button class="btn" type="submit">Generate ASYCUDA XML <span>→</span></button></div>
      </form>
    </section>
    <aside class="panel side-panel"><div class="section-kicker">HOW IT WORKS</div><div class="mini-step"><b>1</b><div><strong>Upload invoice</strong><span>Choose a readable commercial PDF.</span></div></div><div class="mini-step"><b>2</b><div><strong>Extract goods data</strong><span>Invoice fields and line items are mapped.</span></div></div><div class="mini-step"><b>3</b><div><strong>Download XML</strong><span>Receive an ASYCUDA-structured XML file.</span></div></div><div class="template-note"><strong>Template-based output</strong><span>Uses the supplied ASYCUDA XML hierarchy. Review values requiring customs declaration knowledge.</span></div></aside>
  </div>
  <section class="panel history-panel"><div class="history-head"><div><div class="section-kicker">YOUR FILES</div><h2>Recent conversions</h2></div><span class="count-pill"><?=count($rows)?> recent</span></div>
  <?php if(!$rows):?><div class="empty-state"><div class="empty-file">XML</div><strong>No conversions yet</strong><p>Your completed ASYCUDA XML files will appear here.</p></div><?php else:?><div class="table-scroll"><table class="table"><thead><tr><th>Original invoice</th><th>Created</th><th>Output</th></tr></thead><tbody><?php foreach($rows as $r):?><tr><td><strong><?=e($r['original_name'])?></strong></td><td><?=e($r['created_at'])?></td><td><a class="download-link" href="download.php?id=<?=(int)$r['id']?>">↓ Download XML</a></td></tr><?php endforeach?></tbody></table></div><?php endif?></section>
  <p class="disclaimer">ASYCUDA XML is generated from invoice information and the supplied sample structure. Customs codes, valuation, transport and other declaration fields must be checked before official submission.</p>
</main>
<script>
(()=>{const input=document.getElementById('pdfInput'),zone=document.getElementById('dropZone'),name=document.getElementById('fileName');if(!input)return;const show=f=>{if(f)name.textContent=f.name};input.addEventListener('change',()=>show(input.files[0]));['dragenter','dragover'].forEach(e=>zone.addEventListener(e,x=>{x.preventDefault();zone.classList.add('dragging')}));['dragleave','drop'].forEach(e=>zone.addEventListener(e,x=>{x.preventDefault();zone.classList.remove('dragging')}));zone.addEventListener('drop',e=>{if(e.dataTransfer.files.length){input.files=e.dataTransfer.files;show(input.files[0])}})})();
</script>
</body></html>
