<?php
/* Copy this file as config.php, next to content.php on the server (/s/config.php), and fill it in.
   config.php never goes to GitHub.
   bunny_storage_key: Bunny > Storage > jjpous-clips > FTP & API Access > Password.
   cms_password: the password of the CMS (jjpo.us/s/cms.php), the one you choose.
   github_token: on github.com, Settings > Developer settings > Fine-grained tokens > Generate new token,
     Repository access: Only select repositories > jayjayjayp/s, Permissions > Contents: Read and write.
   portfolio_key: a long word of your choice, the same as KEY in the Google script (tools/portfolio): it lets the script
     put the PDFs of the portfolio and the CV on the site. */
return [
  'bunny_storage_zone' => 'jjpous-clips',
  'bunny_storage_host' => 'storage.bunnycdn.com',
  'bunny_storage_key'  => '',
  'cms_password'       => '',
  'github_token'       => '',
  'portfolio_key'      => '',
];
