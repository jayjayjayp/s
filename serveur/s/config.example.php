<?php
/* Copy this file as config.php, next to content.php on the server (/s/config.php), and fill it in.
   config.php never goes to GitHub.
   bunny_storage_key: Bunny > Storage > jjpous-clips > FTP & API Access > Password.
   portfolio_key: a long word of your choice, the same as KEY in the Google script (tools/portfolio): it lets the script
     put the PDFs of the portfolio and the CV on the site.
   The password of the CMS and the GitHub token are not written here: the CMS asks for them the first time
   (jjpo.us/s/cms.php?setup) and keeps them in secrets.php, the password as a hash, the token encrypted.
   An older config.php that still has 'cms_password' and 'github_token' keeps working until that page is used. */
return [
  'bunny_storage_zone' => 'jjpous-clips',
  'bunny_storage_host' => 'storage.bunnycdn.com',
  'bunny_storage_key'  => '',
  'portfolio_key'      => '',
];
