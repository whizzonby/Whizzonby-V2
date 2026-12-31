Encrypted pre-built Whizzonby website bundle (Next.js standalone).
Decrypt on the server with the passphrase given to the owner:
  openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -in whizzonby-web.tar.gz.enc -out whizzonby-web.tar.gz
