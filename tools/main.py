from .scanner import scan_directory


def main():
    files = scan_directory()
    print(f'Found {len(files)}')

    for x in files:
        print(x)
if __name__ == "__main__":
    main()