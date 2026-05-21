<?php

declare(strict_types=1);

if (!isset($adminScriptSrcs) || !is_array($adminScriptSrcs)) {
    $adminScriptSrcs = [];
}
foreach ($adminScriptSrcs as $src) {
    echo '<script src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '"></script>' . "\n";
}
?>
    </main>
  </div>
</body>
</html>
