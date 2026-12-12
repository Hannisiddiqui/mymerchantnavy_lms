import xmlrpc.client

url = "https://mmnin.odoo.com"
db = "mmnin"
username = "support.mymerchantnavy@gmail.com"
password = "aac08ac4a2b071a7fd2613b2d3cd08909eb07f5e_oak"

common = xmlrpc.client.ServerProxy(f'{url}/xmlrpc/2/common')
uid = common.authenticate(db, username, password, {})
models = xmlrpc.client.ServerProxy(f'{url}/xmlrpc/2/object')

# What model is x_status_id?
field_status = models.execute_kw(db, uid, password, 'ir.model.fields', 'search_read',
    [[('model', '=', 'crm.lead'), ('name', 'in', ['x_status_id', 'x_sub_status_id'])]],
    {'fields': ['name', 'relation']}
)
print("Fields:", field_status)

status_model = field_status[0]['relation']
statuses = models.execute_kw(db, uid, password, status_model, 'search_read', [], {'fields': ['id', 'name', 'x_parent_status_id'] if 'x_parent_status_id' in models.execute_kw(db, uid, password, status_model, 'fields_get', [], {}) else ['id', 'name']})
print("Statuses in", status_model, ":")
for s in statuses:
    print(s)

