from fastapi import FastAPI
from fastapi.responses import HTMLResponse
from fastapi.staticfiles import StaticFiles
from pydantic import BaseModel
from pathlib import Path
from enum import Enum
import pandas as pd
import joblib
import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt

# =========================
# CONFIG
# =========================
THRESHOLD = 0.5

app = FastAPI(title="Monthly Sold Forecast (Based on Last 6 Months)")

# =========================
# Load model
# =========================
bundle = joblib.load("models/sold_next_month_model.pkl")
model = bundle["model"]
feature_cols = bundle["feature_cols"]

# =========================
# Load data
# =========================
sales = pd.read_csv("data/monthly_sales.csv")

sales["date"] = pd.to_datetime(
    sales["year"].astype(str) + "-" +
    sales["month"].astype(str) + "-01"
)

sales = sales.sort_values(["product_id", "branch_id", "date"])

# =========================
# Charts folder
# =========================
CHART_DIR = Path("outputs/charts")
CHART_DIR.mkdir(parents=True, exist_ok=True)
app.mount("/charts", StaticFiles(directory=str(CHART_DIR)), name="charts")

# =========================
# Chart generator (ON DEMAND)
# =========================
def ensure_chart(product_id: int, branch_id: int, score: float):
    chart_path = CHART_DIR / f"p{product_id}_b{branch_id}.png"

    if chart_path.exists():
        return chart_path

    g = sales[
        (sales["product_id"] == product_id) &
        (sales["branch_id"] == branch_id)
    ].sort_values("date")

    if g.empty or g["quantity_sold"].sum() == 0:
        return None

    plt.figure(figsize=(8, 4))
    plt.plot(g["date"], g["quantity_sold"], marker="o")
    plt.title(
        f"Product {product_id} | Branch {branch_id}\n"
        f"Next Month Sold Probability = {score:.2f}"
    )
    plt.xlabel("Month")
    plt.ylabel("Quantity Sold")
    plt.xticks(rotation=45)
    plt.ylim(bottom=0)
    plt.grid(True)
    plt.tight_layout()
    plt.savefig(chart_path)
    plt.close()

    return chart_path

# =========================
# Enums & Schemas
# =========================
class StatusEnum(str, Enum):
    sold = "sold"
    not_sold = "not_sold"
    all = "all"

class PredictTopProductsRequest(BaseModel):
    branch_id: int
    top_n: int = 5
    status: StatusEnum = StatusEnum.sold

# =========================
# Feature builder
# =========================
def build_features_from_last6(last6, month_num):
    lag_6, lag_5, lag_4, lag_3, lag_2, lag_1 = last6

    row = {
        "lag_1": lag_1,
        "lag_2": lag_2,
        "lag_3": lag_3,
        "lag_4": lag_4,
        "lag_5": lag_5,
        "lag_6": lag_6,
        "avg_6": sum(last6) / 6,
        "std_6": float(pd.Series(last6).std()),
        "trend_6": lag_1 - lag_6,
        "month_num": int(month_num)
    }

    return pd.DataFrame([row])[feature_cols]

# =========================
# Suggestions
# =========================
def suggest_discount(prob):
    if prob < 0.2:
        return "30%"
    elif prob < 0.35:
        return "20%"
    else:
        return "10%"

def suggest_restock(avg_6, prob):
    return int(round(avg_6 * (1 + prob)))

# =========================
# API
# =========================
@app.get("/")
def home():
    return {"message": "API running", "dashboard": "/dashboard"}

@app.post("/predict/top-products")
def predict_top_products(req: PredictTopProductsRequest):
    df = sales[sales["branch_id"] == req.branch_id]

    results = []
    sold_count = 0
    not_sold_count = 0

    for product_id in df["product_id"].unique():
        g = df[df["product_id"] == product_id].sort_values("date")
        if len(g) < 7:
            continue

        last6 = g["quantity_sold"].tail(6).tolist()
        avg_6 = round(sum(last6) / 6, 2)

        next_month = g["date"].max() + pd.offsets.MonthBegin(1)
        X = build_features_from_last6(last6, next_month.month)
        p = float(model.predict_proba(X)[0, 1])

        decision = p >= THRESHOLD

        if decision:
            sold_count += 1
        else:
            not_sold_count += 1

        if req.status == StatusEnum.sold and not decision:
            continue
        if req.status == StatusEnum.not_sold and decision:
            continue

        item = {
            "product_id": int(product_id),
            "avg_last_6_months": avg_6,
            "prob_sold_next_month": round(p, 3),
            "decision": "SOLD" if decision else "NOT SOLD",
            "suggestion": (
                f"Restock ≈ {suggest_restock(avg_6, p)} units"
                if decision else
                f"Discount {suggest_discount(p)}"
            )
        }

        results.append(item)

    if req.status == StatusEnum.not_sold:
        results.sort(key=lambda x: x["prob_sold_next_month"])
    else:
        results.sort(key=lambda x: x["prob_sold_next_month"], reverse=True)

    return {
        "results": results[:req.top_n],
        "summary": {
            "sold": sold_count,
            "not_sold": not_sold_count
        }
    }

@app.get("/chart/{product_id}/{branch_id}")
def get_chart(product_id: int, branch_id: int):
    g = sales[
        (sales["product_id"] == product_id) &
        (sales["branch_id"] == branch_id)
    ].sort_values("date")

    if len(g) < 7:
        return {"error": "Not enough data"}

    last6 = g["quantity_sold"].tail(6).tolist()
    next_month = g["date"].max() + pd.offsets.MonthBegin(1)
    X = build_features_from_last6(last6, next_month.month)
    p = float(model.predict_proba(X)[0, 1])

    ensure_chart(product_id, branch_id, p)
    return {"chart_url": f"/charts/p{product_id}_b{branch_id}.png"}

# =========================
# Dashboard
# =========================
@app.get("/dashboard", response_class=HTMLResponse)
def dashboard():
    return """
<!DOCTYPE html>
<html>
<head>
<title>Sales Forecast Dashboard</title>
<style>
body { font-family: Arial; margin: 40px; }
.counter { font-size: 18px; margin: 10px 0; }
canvas { margin-top: 20px; }
table { border-collapse: collapse; width: 100%; margin-top: 20px; }
th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
th { background: #f4f4f4; }
</style>
</head>
<body>

<h2>📊 Monthly Sales Forecast</h2>

Branch <input id="branch" value="1">
Top N <input id="topn" value="5">

Status
<select id="status">
  <option value="sold">Sold</option>
  <option value="not_sold">Not Sold</option>
  <option value="all">All</option>
</select>

<button onclick="run()">Predict</button>

<div class="counter">
  🟩 Sold: <span id="soldCount">0</span> |
  🟥 Not Sold: <span id="notSoldCount">0</span>
</div>

<canvas id="summaryChart" width="300" height="150"></canvas>

<table>
<thead>
<tr>
<th>Product</th>
<th>Avg 6 Months</th>
<th>Prob</th>
<th>Decision</th>
<th>Suggestion</th>
<th>Chart</th>
</tr>
</thead>
<tbody id="tbody"></tbody>
</table>

<script>
function drawBarChart(sold, notSold) {
  const c = document.getElementById("summaryChart");
  const ctx = c.getContext("2d");
  ctx.clearRect(0,0,c.width,c.height);

  const max = Math.max(sold, notSold, 1);
  ctx.fillStyle = "green";
  ctx.fillRect(50, 150 - (sold/max)*120, 50, (sold/max)*120);

  ctx.fillStyle = "red";
  ctx.fillRect(150, 150 - (notSold/max)*120, 50, (notSold/max)*120);

  ctx.fillStyle = "black";
  ctx.fillText("Sold", 55, 145);
  ctx.fillText("Not Sold", 140, 145);
}

async function run() {
  const branchValue = document.getElementById("branch").value;
  const topnValue = document.getElementById("topn").value;
  const statusValue = document.getElementById("status").value;

  const res = await fetch("/predict/top-products", {
    method: "POST",
    headers: {"Content-Type": "application/json"},
    body: JSON.stringify({
      branch_id: parseInt(branchValue),
      top_n: parseInt(topnValue),
      status: statusValue
    })
  });

  const data = await res.json();
  tbody.innerHTML = "";

  soldCount.innerText = data.summary.sold;
  notSoldCount.innerText = data.summary.not_sold;

  drawBarChart(data.summary.sold, data.summary.not_sold);

  data.results.forEach(r => {
    tbody.innerHTML += `
      <tr>
        <td>${r.product_id}</td>
        <td>${r.avg_last_6_months}</td>
        <td>${r.prob_sold_next_month}</td>
        <td>${r.decision}</td>
        <td>${r.suggestion}</td>
        <td>
          <button onclick="viewChart(${r.product_id})">View</button>
        </td>
      </tr>
    `;
  });
}

function viewChart(pid) {
  fetch(`/chart/${pid}/${branch.value}`)
    .then(r => r.json())
    .then(d => window.open(d.chart_url, "_blank"));
}
</script>

</body>
</html>
"""
