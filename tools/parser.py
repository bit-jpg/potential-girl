from .config import (
    PROJECT_ROOT,
    SUPPORTED_SYNTAX,
    IGNORED_SYNTAX
)

def parse_file(file_path):
    with open(file_path, 'r') as f:
        for line in f:
            line = line.strip().split()
            print(line)


if __name__ == '__main__':
    parse_file('/opt/lampp/htdocs/potential-girl/pages/404.php')