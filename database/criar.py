import sqlite3

def criar_banco():
    conn = sqlite3.connect('laundry_db_sqlite3.db')
    cursor = conn.cursor()
    
    with open('modulagem_sqlite3.sql', 'r') as f:
        cursor.executescript(f.read())
    
    conn.commit()
    conn.close()
    print("Banco de dados criado com sucesso!")

if __name__ == "__main__":
    criar_banco()