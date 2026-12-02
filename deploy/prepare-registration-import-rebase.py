"""Prepare, but do not activate, the correction for the separately gated import release."""
import hashlib
from pathlib import Path
import subprocess
import sys

source = Path('/root/clubunio-svs-production/code/app/ClubUnio/Services/SvsDeltaImporter.php')
original = source.read_bytes()
assert hashlib.sha256(original).hexdigest() == '328f0d1aec66235b2322730ff9da20548089c330944a90da21b191f96ab44d66'
text = original.decode()
old = "if($name!=='snapshot'&&$name!=='snapshot_encrypted'){$plain=$this->sourceCrypt->decryptString($desired[$name]);$desired[$name]=$this->targetCrypt->encryptString($plain);}"
new = """if($name!=='snapshot'&&$name!=='snapshot_encrypted'){
                        $plain=$this->sourceCrypt->decryptString($desired[$name]);
                        if($table==='registrations'&&$name==='applicant_encrypted'){
                            // Preserve the source hash contract while persisting native target IDs.
                            $sourceValueForHash=$plain;
                            $plain=json_encode(RegistrationLookupReferences::rebase(
                                json_decode($plain,true,512,JSON_THROW_ON_ERROR),
                                fn(string $parent,int $id):int=>(int)$this->native($parent,$id)
                            ),JSON_THROW_ON_ERROR);
                        }
                        $desired[$name]=$this->targetCrypt->encryptString($plain);
                    }"""
assert text.count(old) == 1
text = text.replace(old, new)
anchor = "                $encrypted=str_ends_with($name,'_encrypted')||$name==='encrypted_value'||$name==='snapshot';"
assert text.count(anchor) == 1
text = text.replace(anchor, anchor + '\n                $sourceValueForHash=null;')
anchor = '                $newHash=$this->hash($value);'
assert text.count(anchor) == 1
text = text.replace(anchor, '                $newHash=$this->hash($sourceValueForHash??$value);')
destination = Path(sys.argv[1])
assert destination.parent.is_dir() and not destination.exists() and destination != source
destination.write_text(text)
subprocess.run(['/RunCloud/Packages/php83rc/bin/php', '-l', str(destination)], check=True)
assert source.read_bytes() == original
print('Prepared only; running import code, release pins and activation unchanged.')
