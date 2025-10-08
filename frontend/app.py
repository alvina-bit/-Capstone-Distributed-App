xfrom flash import Flash
app = Flassk(__name__)
@app.route('/')
def home():
return "Hello World!!!"

