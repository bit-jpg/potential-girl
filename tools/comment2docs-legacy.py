VERSION = 0.1
import os, sys
OUT_EXT = ".md"
OUT_DIR = 'output'
from pathlib import Path

script_dir = Path(__file__).resolve().parent

def greet():
    try:
        print(f"comment2docs.py {VERSION}v")
        print(f"Script Dir: {script_dir}")
        print(f"output will be saved at {script_dir}/{OUT_DIR}")
        input("Press enter to Continue")
    except KeyboardInterrupt:
        print("\nBye")
        sys.exit()
        


def main():
    ignored_files = ['jpg', 'jpeg', 'css', 'js','sql', 'md', 'htaccess', 'html', 'png', 'svg', 'py']
    print(f"Checking output dir...")
    if Path("output").is_dir():
        print("Folder Exists!")
    else:
        print("It doesn't exist Creating..")
        os.makedirs(OUT_DIR)
    for root, dirs, files in os.walk('..'):
        if ".git" in root:
            continue
        for i,f in enumerate(files):
            # str.rfind() would be better but eh we need a quick prototype
            fs = f.split('.')
            try:
                file_name = fs[0]
                file_ext = Path(f).suffix.lower().lstrip('.')
            except Exception as e:
                print(f"WARN: Caught an error: {e}")
                print(f"file {f} probably has no extentsions")
            if not file_ext in ignored_files:
                try:
                    with open(f"{root}/{f}", 'r') as test:
                        print(f.center(60,'-'))
                        # There are probably more ways to implement this
                        with open(f"{script_dir}/{OUT_DIR}/{file_name}.md", 'w') as what_the_fuck:
                            # And I choose the worst possible way
                            for x in test:
                                x = x.strip()
                                # do you love nested if statements?
                                if x.startswith("/*") or x.startswith("*"):
                                    if x.startswith("/**"):
                                        continue
                                    what_the_fuck.write(x.replace('/*','').replace('*','').replace('*/','').replace('/','').strip()+'\n')
                                

                except Exception as e:
                    print(f"smt: {e}")
    print(f"All is done! You can now edit it. Do remember that running this will overwrite all files under {root}/{OUT_DIR}")

greet()
main()