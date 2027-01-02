'''
comments2docs.py
Auto generates documentation using comments from php files
'''
version = 0.2
import os, sys
from pathlib import Path

script_name = Path(__file__).name
script_dir = Path(__file__).resolve().parent
target_dir = Path('..').resolve()

excluded_folders = {'misc','Databases','css','images','js','.git','tools'}
allowed_file_extention = {'.php'}
print(f'{script_name}')

def info():
    print("Info".center(60,'-'))
    print(f"Script location: {script_dir}")
    print(f'Scan dir: {target_dir}')
    print(f'Version: {version}')

def get_files(what_directory):
    # To avoid headaches, I'm just going to scan all folders
    filtered_path = []
    for root, dirs, files in os.walk(what_directory):
        if '.git' in root:
            continue
        for i,f in enumerate(files):
            file_extention = Path(f).suffix
            if file_extention in allowed_file_extention:
                current_path = f'{root}/{f}'
                filtered_path.append(current_path)
    return filtered_path

get_files(target_dir)
