from .config import (
    SUPPORTED_SYNTAX,
    IGNORED_SYNTAX
)

from pathlib import Path

def parse_file(file_path):
    '''
    Retuns file_name and the cleaned output.
    file_name will be used by generator.py
    '''
    temp = ''
    file_name = Path(file_path).name

    if Path(file_path).is_file():
        with open(file_path, 'r') as f:
            for line in f:
                line = line.strip().split()
                if any(syntax in SUPPORTED_SYNTAX for syntax in line):
                    for parts in line:
                        if parts in SUPPORTED_SYNTAX:
                            continue
                        elif any(parts in IGNORED_SYNTAX for syntax in line):
                            continue
                        temp += parts + ' '
    else:
        raise ValueError(f"Invalid Path: {file_path}")
    return file_name, temp.strip()


if __name__ == '__main__':
    print("To test this module, enter a path. It should output the comments")
    test_file = input('> ')
    value = parse_file(test_file)

    for things in value:
        print(things)
