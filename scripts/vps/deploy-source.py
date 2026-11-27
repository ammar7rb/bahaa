#!/usr/bin/env python3
"""Deploy repository main, preserving private/runtime data; no implicit migrations."""
import contextlib,fcntl,hashlib,json,os,pathlib,shutil,subprocess,sys,tarfile,tempfile,time
REPO=pathlib.Path('/home/sigma-eg/git/sigma-site.git');SITE=pathlib.Path('/home/sigma-eg/htdocs/sigma-eg.net');STATE=pathlib.Path('/home/sigma-eg/git/source-deployments')
def run(*args,cwd=None):return subprocess.check_output(args,cwd=cwd or SITE,stderr=subprocess.STDOUT)
def git(*args):return run('git','--git-dir='+str(REPO),*args)
def protected(p):
 name=pathlib.PurePosixPath(p).name.lower()
 return p.startswith(('storage/','vendor/','node_modules/','bootstrap/cache/','public/storage/','.well-known/')) or name.startswith('.env') and name!='.env.example' or name.endswith(('.key','.pem','.p12','.pfx','.sql','.log','.sqlite')) or 'apple-authkey' in name or p.startswith('.deploy-')
def theme_asset_mirror(stage):
 # With the web root at public/, theme assets are served from the ignored copy
 # public/themes/<theme>/public. Mirror every differing file from the release so
 # deployed CSS/JS actually reach browsers (the copy was never refreshed before).
 pairs=[]
 for src in sorted((stage/'resources/themes').glob('*/public/**/*')):
  if not src.is_file():continue
  rel=src.relative_to(stage/'resources/themes')
  theme=rel.parts[0]
  if not (SITE/'public/themes'/theme).is_dir():continue
  dest=SITE/'public/themes'/rel
  if dest.is_symlink() or dest.resolve()!=SITE.resolve()/'public/themes'/rel:
   raise RuntimeError('Unsafe theme mirror destination: '+rel.as_posix())
  if dest.is_file() and dest.read_bytes()==src.read_bytes():continue
  pairs.append((src,dest,'public/themes/'+rel.as_posix()))
 return pairs
def replace_theme_asset(src,dest,mode=None):
 dest.parent.mkdir(parents=True,exist_ok=True)
 fd,name=tempfile.mkstemp(prefix='.'+dest.name+'.',suffix='.deploy-next',dir=dest.parent)
 os.close(fd)
 tmp=pathlib.Path(name)
 try:
  shutil.copy2(src,tmp)
  if mode is not None:os.chmod(tmp,mode)
  os.replace(tmp,dest)
 finally:
  tmp.unlink(missing_ok=True)
def normalized(data):return data if b'\0' in data else data.replace(b'\r\n',b'\n')
def verify(rev):
 paths=[p for p in git('ls-tree','-r','--name-only','-z',rev).decode().rstrip('\0').split('\0') if not protected(p)]
 process=subprocess.Popen(['git','--git-dir='+str(REPO),'cat-file','--batch'],stdin=subprocess.PIPE,stdout=subprocess.PIPE)
 mismatches=[]
 try:
  for p in paths:
   process.stdin.write((rev+':'+p+'\n').encode());process.stdin.flush();header=process.stdout.readline().split();size=int(header[-1]);expected=process.stdout.read(size);process.stdout.read(1)
   f=SITE/p
   if not f.is_file() or normalized(f.read_bytes())!=normalized(expected):mismatches.append(p)
 finally:process.stdin.close();process.stdout.close();process.wait()
 if mismatches:raise RuntimeError('Source differs from deployed commit: '+', '.join(mismatches[:12]))
 return len(paths)
def artisan(*args):return run('php8.3','artisan',*args)
APPROVED_MIGRATIONS = ['database/migrations/2026_11_10_000001_add_public_product_identity.php', 'database/migrations/2026_11_10_000003_create_product_display_orders.php', 'database/migrations/2026_11_10_000001_create_business_rate_rules.php', 'database/migrations/2026_11_11_000001_extend_product_view_adjustments.php', 'database/migrations/2026_11_11_000002_create_admin_notification_batches.php', 'database/migrations/2026_11_11_130000_add_vendor_support_message_sender.php', 'database/migrations/2026_11_18_000001_invalidate_untrusted_verification_codes.php', 'database/migrations/2026_11_18_000002_revoke_legacy_seller_api_tokens.php', 'database/migrations/2026_11_19_000001_add_guest_user_access_token.php', 'database/migrations/2026_11_19_000002_add_withdraw_request_payout_proof.php', 'database/migrations/2026_11_21_000001_create_product_groups.php', 'database/migrations/2026_11_22_000001_make_seller_email_nullable.php', 'database/migrations/2026_11_24_000001_add_sigma_pricing_to_egypt_shipping_zone_rates.php', 'database/migrations/2026_11_25_000001_customer_payout_methods_and_cancellation_fees.php', 'database/migrations/2026_11_27_000001_add_medical_device_link_to_products.php']
def backup_database(backup):
 envfile=SITE/'.env';envcopy=backup/'environment-before';shutil.copy2(envfile,envcopy);os.chmod(envcopy,0o600)
 code='require "'+str(SITE/'vendor/autoload.php')+'"; $e=Dotenv\\Dotenv::parse(file_get_contents("'+str(envfile)+'")); echo json_encode(array_intersect_key($e,array_flip(["DB_HOST","DB_PORT","DB_DATABASE","DB_USERNAME","DB_PASSWORD"])));'
 values=json.loads(subprocess.check_output(['php8.3','-r',code],stderr=subprocess.DEVNULL))
 if not all(values.get(key) for key in ['DB_HOST','DB_DATABASE','DB_USERNAME']):raise RuntimeError('Database backup credentials unavailable')
 dump=backup/'database-before.sql'
 environment=os.environ.copy();environment['MYSQL_PWD']=values.get('DB_PASSWORD','')
 subprocess.check_call(['mysqldump','--single-transaction','--skip-lock-tables','--no-tablespaces',
  '--host='+values['DB_HOST'],'--port='+str(values.get('DB_PORT') or 3306),'--user='+values['DB_USERNAME'],
  '--result-file='+str(dump),values['DB_DATABASE']],env=environment,stdout=subprocess.DEVNULL)
 if dump.stat().st_size<1024:raise RuntimeError('Database backup is empty')
 os.chmod(dump,0o600)

def deploy(target):
 if not all(c in '0123456789abcdef' for c in target) or len(target)!=40:raise RuntimeError('Invalid revision')
 if git('rev-parse','refs/heads/main').decode().strip()!=target:raise RuntimeError('Target is not current main')
 current=(SITE/'.deploy-current').read_text().strip();git('merge-base','--is-ancestor',current,target)
 if (SITE/'storage/framework/down').exists():raise RuntimeError('Site already in maintenance')
 verified=verify(current)
 if target==current:return {'commit':target,'verified_source_files':verified,'already_current':True}
 changes=git('diff','--name-only','-z',current,target).decode().rstrip('\0').split('\0')
 if any(protected(p) for p in changes):raise RuntimeError('Protected runtime path in commit')
 migrations = [p for p in changes if p.startswith('database/migrations/')]
 if migrations and not set(migrations).issubset(APPROVED_MIGRATIONS):raise RuntimeError('Unreviewed schema release')
 dependencies_changed = any(p in ('composer.json','composer.lock') for p in changes)
 if dependencies_changed:
  approval = REPO/'APPROVED_DEPENDENCY_RELEASE'
  if not approval.is_file() or approval.read_text().strip() != target:
   raise RuntimeError('Dependency changes require approval for this revision')
 STATE.mkdir(mode=0o700,exist_ok=True);release=STATE/(target+'-'+str(int(time.time())));release.mkdir(mode=0o700);stage=release/'stage';backup=release/'backup';stage.mkdir();backup.mkdir()
 archive=git('archive',target);archivefile=release/'source.tar';archivefile.write_bytes(archive)
 with tarfile.open(archivefile) as tar:
  for member in tar.getmembers():
   if member.issym() or member.islnk() or pathlib.PurePosixPath(member.name).is_absolute() or '..' in pathlib.PurePosixPath(member.name).parts:raise RuntimeError('Unsafe source archive entry')
  tar.extractall(stage,filter='data')
 for p in changes:
  f=stage/p
  if f.is_file() and p.endswith('.php'):run('php8.3','-l',str(f))
 if dependencies_changed:
  run('php8.3','composer.phar','audit','--locked','--no-dev','--no-interaction',cwd=stage)
  run('php8.3','composer.phar','install','--no-dev','--no-plugins','--no-scripts','--prefer-dist',
      '--no-interaction','--no-progress','--optimize-autoloader',cwd=stage)
  run('php8.3','composer.phar','check-platform-reqs','--no-dev',cwd=stage)
 existed=[]
 for p in changes:
  f=SITE/p
  if f.is_file():dest=backup/p;dest.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(f,dest);existed.append(p)
 mirrors=theme_asset_mirror(stage);mirrored_existing=set();mirrored_applied=[]
 for src,dest,rel in mirrors:
  if dest.is_file():bk=backup/rel;bk.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(dest,bk);mirrored_existing.add(rel)
 (release/'previous.json').write_text(json.dumps({'commit':current,'files':existed,'changes':changes,'theme_assets':[m[2] for m in mirrors]},indent=2))
 if migrations:backup_database(backup)
 copied=False;down=False;old_vendor_saved=False
 try:
  artisan('down','--retry=15');down=True;verify(current);copied=True
  for p in changes:
   f=stage/p;dest=SITE/p
   if f.is_file():
    dest.parent.mkdir(parents=True,exist_ok=True);tmp=dest.with_name(dest.name+'.deploy-next');shutil.copy2(f,tmp);os.chmod(tmp,0o755 if p.endswith('.sh') else 0o644);os.replace(tmp,dest)
   elif dest.is_file():dest.unlink()
  for src,dest,rel in mirrors:
   replace_theme_asset(src,dest,0o644);mirrored_applied.append((dest,rel))
  if dependencies_changed:
   os.replace(SITE/'vendor',backup/'vendor')
   old_vendor_saved=True
   os.replace(stage/'vendor',SITE/'vendor')
  artisan('optimize:clear')
  if dependencies_changed:artisan('package:discover')
  for migration in migrations:artisan('migrate','--path='+migration,'--force')
  artisan('view:cache');count=verify(target);artisan('queue:restart');artisan('up');down=False
  for url in ['https://sigma-eg.net/','https://sigma-eg.net/api/v1/config']:
   status=run('curl','--max-time','30','-sS','-o','/dev/null','-w','%{http_code}',url).decode()
   if status!='200':raise RuntimeError('Health check failed: '+url+' HTTP '+status)
  marker=SITE/'.deploy-current.next';marker.write_text(target+'\n');os.replace(marker,SITE/'.deploy-current')
  if migrations:
   database_backup={'path':str(backup/'database-before.sql'),'bytes':(backup/'database-before.sql').stat().st_size,'sha256':hashlib.sha256((backup/'database-before.sql').read_bytes()).hexdigest()}
   (release/'database-backup-verification.json').write_text(json.dumps(database_backup,indent=2))
  result={'commit':target,'previous':current,'verified_source_files':count,'changed_files':changes,'deployed_at_utc':time.strftime('%Y-%m-%dT%H:%M:%SZ',time.gmtime()),'health':'200','schema_changes':migrations,'dependency_release':dependencies_changed,'theme_assets_mirrored':len(mirrors)};(release/'verification.json').write_text(json.dumps(result,indent=2));(REPO/'last-source-deploy.json').write_text(json.dumps(result,indent=2));return result
 except BaseException:
  if old_vendor_saved:
   if (SITE/'vendor').exists():os.replace(SITE/'vendor',release/'failed-vendor')
   os.replace(backup/'vendor',SITE/'vendor')
  if copied:
   for p in changes:
    dest=SITE/p
    if p in existed:shutil.copy2(backup/p,dest)
    elif dest.is_file():dest.unlink()
   for dest,rel in reversed(mirrored_applied):
    if rel in mirrored_existing:replace_theme_asset(backup/rel,dest)
    else:dest.unlink(missing_ok=True)
   with contextlib.suppress(Exception):
    artisan('optimize:clear')
    if old_vendor_saved:artisan('package:discover')
    artisan('view:cache')
  raise
 finally:
  if down or (SITE/'storage/framework/down').exists():artisan('up')
if __name__=='__main__':
 try:
  with open(REPO/'deploy.lock','a') as lock:
   fcntl.flock(lock,fcntl.LOCK_EX)
   if sys.argv[1]=='verify':result={'commit':sys.argv[2],'verified_source_files':verify(sys.argv[2])}
   else:result=deploy(sys.argv[1])
  print(json.dumps(result))
 except Exception as e:print(str(e),file=sys.stderr);sys.exit(1)
