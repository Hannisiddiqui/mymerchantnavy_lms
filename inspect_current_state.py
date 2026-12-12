import xmlrpc.client

url = "https://mmnin.odoo.com"
db = "mmnin"
username = "support.mymerchantnavy@gmail.com"
password = "aac08ac4a2b071a7fd2613b2d3cd08909eb07f5e_oak"

common = xmlrpc.client.ServerProxy(f'{url}/xmlrpc/2/common')
uid = common.authenticate(db, username, password, {})
models = xmlrpc.client.ServerProxy(f'{url}/xmlrpc/2/object')

# 1. Check Action 413 and Menu 231
act413 = models.execute_kw(db, uid, password, 'ir.actions.act_window', 'search_read', [[('id', '=', 413)]], {'fields': ['name']})
print("Action 413:", act413)

# 2. Check Action 252 (MMN Admissions Pipeline)
act252 = models.execute_kw(db, uid, password, 'ir.actions.act_window', 'read', [[252]], {'fields': ['name', 'res_model', 'view_mode', 'domain', 'context']})
print("Action 252:", act252)

# 3. Check Menu 153 (Admissions Pipeline)
menu153 = models.execute_kw(db, uid, password, 'ir.ui.menu', 'read', [[153]], {'fields': ['name', 'action', 'parent_id']})
print("Menu 153:", menu153)

# 4. Check Server Action 336 code
sa336 = models.execute_kw(db, uid, password, 'ir.actions.server', 'read', [[336]], {'fields': ['name', 'code']})
print("SA 336 Code:\n", sa336[0]['code'])

