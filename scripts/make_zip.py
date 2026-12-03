import os
import zipfile

zip_filename = 'wa-agent.zip'
source_dir = os.path.dirname(os.path.abspath(__file__))

exclude_dirs = {'.git', 'scratch', '.idea', '.vscode'}
exclude_files = {zip_filename, 'make_zip.php', 'make_zip.py', 'wa-agent-clean.zip', 'ai-agent.zip'}

print(f"Creating {zip_filename}...")

with zipfile.ZipFile(os.path.join(source_dir, zip_filename), 'w', zipfile.ZIP_DEFLATED) as zipf:
    for root, dirs, files in os.walk(source_dir):
        # Filter out excluded directories in-place
        dirs[:] = [d for d in dirs if d not in exclude_dirs]
        
        for file in files:
            if file in exclude_files:
                continue
            
            full_path = os.path.join(root, file)
            rel_path = os.path.relpath(full_path, source_dir)
            # Ensure POSIX forward slashes for Linux compatibility
            posix_path = rel_path.replace('\\', '/')
            
            zipf.write(full_path, posix_path)

size_mb = os.path.getsize(os.path.join(source_dir, zip_filename)) / (1024 * 1024)
print(f"SUCCESS: Created {zip_filename} ({size_mb:.2f} MB) with POSIX slashes.")
